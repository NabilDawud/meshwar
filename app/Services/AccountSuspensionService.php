<?php

namespace App\Services;

use App\Models\AdminAction;
use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\LocationShare;
use App\Models\SpecialOffer;
use App\Models\SpecialRequest;
use App\Models\StreetPassenger;
use App\Models\User;
use App\Notifications\MishwarNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Suspends an account and restores it. Nobody may be left waiting for a trip that will not happen, so the
 * upcoming trips of the account are cancelled and the people on them are told.
 */
class AccountSuspensionService
{
    /**
     * How many trips a suspension cancels, and how many other people are on them.
     *
     * @return array{trips: int, people: int}
     */
    public function effects(User $account): array
    {
        $bookings = $this->upcomingBookings($account);
        $privateTrips = $this->upcomingPrivateTrips($account);

        $people = $bookings->map(fn (Booking $booking) => $this->otherPersonOnBooking($booking, $account)?->id)
            ->concat($privateTrips->map(fn (SpecialRequest $trip) => $this->otherPersonOnPrivateTrip($trip, $account)?->id))
            ->filter()
            ->unique();

        return ['trips' => $bookings->count() + $privateTrips->count(), 'people' => $people->count()];
    }

    public function suspend(User $account, User $admin): void
    {
        DB::transaction(function () use ($account, $admin): void {
            // A booking locks its route first. Waiting for that lock here means a booking made at this very
            // moment is either cancelled below or refused there.
            DriverRoute::query()->where('driver_id', $account->id)->lockForUpdate()->get();
            $account = User::query()->lockForUpdate()->findOrFail($account->id);

            if ($account->suspended_at !== null) {
                return;
            }

            $account->forceFill(['suspended_at' => now()])->save();
            $this->forgetLocations($account);
            $account->pushSubscriptions()->delete();
            $cancelled = $this->cancelBookings($account) + $this->cancelPrivateTrips($account);
            $this->endOpenRequestsAndOffers($account);

            $this->log('account_suspended', $account, $admin, 'فعّال', "موقوف، رحلات أُلغيت: {$cancelled}");
        });
    }

    /**
     * Open the account again. Trips that were cancelled stay cancelled, because the people on them made other plans.
     */
    public function restore(User $account, User $admin): void
    {
        DB::transaction(function () use ($account, $admin): void {
            $account = User::query()->lockForUpdate()->findOrFail($account->id);

            if ($account->suspended_at === null) {
                return;
            }

            $account->forceFill(['suspended_at' => null])->save();

            $this->log('account_restored', $account, $admin, 'موقوف', 'فعّال');
        });
    }

    private function log(string $action, User $account, User $admin, string $before, string $after): void
    {
        AdminAction::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'subject' => AdminAction::nameOf($account),
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * The phone cannot end a trip or a location share any more, so both end here.
     */
    private function forgetLocations(User $account): void
    {
        DriverRoute::query()->where('driver_id', $account->id)->update(DriverRoute::NO_LIVE_TRIP);
        StreetPassenger::allGetOff([$account->id]);

        LocationShare::query()
            ->where(fn (Builder $share) => $share->where('rider_id', $account->id)->orWhere('driver_id', $account->id))
            ->whereIn('status', ['requested', 'active'])
            ->update(['status' => 'ended', 'last_latitude' => null, 'last_longitude' => null]);
    }

    private function cancelBookings(User $account): int
    {
        return $this->upcomingBookings($account)->each(function (Booking $booking) use ($account): void {
            $driverIsGone = $booking->rider_id !== $account->id;

            $booking->update([
                'status' => $driverIsGone ? 'cancelled_by_driver' : 'cancelled_by_rider',
                'cancellation_reason' => $driverIsGone ? Booking::DRIVER_GONE : null,
            ]);

            $date = $booking->day()->toDateString();

            $this->otherPersonOnBooking($booking, $account)?->notify(new MishwarNotification(
                title: 'أُلغي الحجز',
                message: $driverIsGone
                    ? "أُلغي حجزك ليوم {$date} على رحلة {$booking->route->name}. ".Booking::DRIVER_GONE
                    : "الراكب {$account->name} لم يعد متاحاً على مشوار، فأُلغي حجزه ليوم {$date} على رحلة {$booking->route->name}. مقاعده متاحة الآن.",
                type: 'booking',
                icon: 'warn',
                actionUrl: $driverIsGone ? route('rider.bookings') : route('driver.manifest', ['date' => $date]),
                extra: ['booking_id' => $booking->id, 'status' => $booking->status],
                phoneUntil: GazaTime::endOf($booking->day()),
            ));
        })->count();
    }

    private function cancelPrivateTrips(User $account): int
    {
        return $this->upcomingPrivateTrips($account)->each(function (SpecialRequest $trip) use ($account): void {
            $driverIsGone = $trip->rider_id !== $account->id;
            $otherPerson = $this->otherPersonOnPrivateTrip($trip, $account);

            $trip->update(['status' => 'cancelled', 'accepted_offer_id' => null]);
            $trip->offers()->update(['status' => 'rejected']);

            $otherPerson?->notify(new MishwarNotification(
                title: 'أُلغي المشوار الخاص',
                message: ($driverIsGone ? 'السائق' : 'الراكب')." {$account->name} لم يعد متاحاً على مشوار، فأُلغي المشوار الخاص ليوم {$trip->departure_date->toDateString()} ({$trip->origin_name} إلى {$trip->destination_name})."
                    .($driverIsGone ? ' يمكنك إرسال طلب جديد.' : ''),
                type: 'offer',
                icon: 'warn',
                actionUrl: $driverIsGone ? route('rides.requests') : route('driver.offers'),
                extra: ['request_id' => $trip->id],
                phoneUntil: GazaTime::endOf($trip->departure_date),
            ));
        })->count();
    }

    /**
     * Nobody has agreed to a trip here yet, so nobody needs a message.
     */
    private function endOpenRequestsAndOffers(User $account): void
    {
        SpecialRequest::query()->where('rider_id', $account->id)->where('status', 'open')->update(['status' => 'cancelled']);
        SpecialOffer::query()->where('driver_id', $account->id)->where('status', 'pending')->update(['status' => 'rejected']);
    }

    /**
     * @return Collection<int, Booking>
     */
    private function upcomingBookings(User $account): Collection
    {
        return Booking::query()
            ->upcoming()
            ->where(fn (Builder $booking) => $booking
                ->where('rider_id', $account->id)
                ->orWhereHas('route', fn (Builder $route) => $route->where('driver_id', $account->id)))
            ->with(['rider', 'route.driver'])
            ->get();
    }

    /**
     * @return Collection<int, SpecialRequest>
     */
    private function upcomingPrivateTrips(User $account): Collection
    {
        return SpecialRequest::query()
            ->where('status', 'accepted')
            ->whereDate('departure_date', '>=', GazaTime::today())
            ->where(fn (Builder $trip) => $trip
                ->where('rider_id', $account->id)
                ->orWhereHas('acceptedOffer', fn (Builder $offer) => $offer->where('driver_id', $account->id)))
            ->with(['rider', 'acceptedOffer.driver'])
            ->get();
    }

    private function otherPersonOnBooking(Booking $booking, User $account): ?User
    {
        return $booking->rider_id === $account->id ? $booking->route?->driver : $booking->rider;
    }

    private function otherPersonOnPrivateTrip(SpecialRequest $trip, User $account): ?User
    {
        return $trip->rider_id === $account->id ? $trip->acceptedOffer?->driver : $trip->rider;
    }
}
