<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\MishwarNotification;
use Illuminate\Support\Collection;

/**
 * What happens to booked riders when a driver takes a day off or gives up a route.
 */
class BookingCancellation
{
    /**
     * Confirmed trips ahead, on every route of a driver.
     *
     * @return Collection<int, Booking>
     */
    public function bookingsAhead(User $driver): Collection
    {
        return Booking::query()
            ->upcoming()
            ->whereIn('route_id', $driver->driverRoutes()->select('id'))
            ->with(['rider', 'route'])
            ->get();
    }

    /**
     * What the driver has to agree to first.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public function question(Collection $bookings, string $where): string
    {
        return "عدد الركاب الذين حجزوا معك {$where}: {$this->riders($bookings)}. إن أكملت فسنلغي حجوزاتهم ونخبرهم بذلك.";
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    public function riders(Collection $bookings): int
    {
        return $bookings->unique('rider_id')->count();
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    public function cancel(Collection $bookings, string $reason): void
    {
        $bookings
            ->filter(fn (Booking $booking): bool => $booking->moveOn('confirmed', ['status' => 'cancelled_by_driver', 'cancellation_reason' => $reason]))
            ->each(fn (Booking $booking) => $booking->rider->notify(new MishwarNotification(
                title: 'أُلغي الحجز',
                message: "أُلغي حجزك ليوم {$booking->day()->toDateString()} على رحلة {$booking->route->name}. {$reason}",
                type: 'booking',
                icon: 'warn',
                actionUrl: route('rider.bookings'),
                extra: ['booking_id' => $booking->id, 'status' => $booking->status],
                phoneUntil: GazaTime::endOf($booking->day()),
            )));
    }
}
