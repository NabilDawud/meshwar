<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\SpecialOffer;
use App\Models\SpecialRequest;
use App\Models\StreetPassenger;
use App\Models\TripRating;
use App\Services\GazaTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TripHistoryController extends Controller
{
    /**
     * Retrieve completed trip history for the authenticated rider.
     * Includes both completed transit bookings and completed special charter trips.
     */
    public function riderHistory(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role === 'driver') {
            return response()->json(['error' => 'حساب الراكب مطلوب'], 403);
        }

        $withRating = fn (BelongsTo $driver): BelongsTo => $driver->withRatingSummary();

        [$total, $fares, $paging, $trips] = $this->finishedTrips(
            $request,
            Booking::query()->where('rider_id', $user->id)->with(['route.driver' => $withRating, 'route.driver.vehicle', 'rating']),
            SpecialRequest::query()->where('rider_id', $user->id)->with(['acceptedOffer.driver' => $withRating, 'acceptedOffer.driver.vehicle', 'rating']),
            fn (Booking|SpecialRequest $trip): array => $this->tripForRider($trip),
        );

        return response()->json([
            'ok' => true,
            'total_trips' => $total,
            'total_spent_ils' => $fares,
            ...$paging,
            'trips' => $trips,
        ]);
    }

    /**
     * Retrieve completed trip history for the authenticated driver.
     * Includes statistics on total trips, earnings in ILS, and received ratings.
     */
    public function driverHistory(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب لعرض هذا السجل'], 403);
        }

        [$total, $fares, $paging, $trips] = $this->finishedTrips(
            $request,
            Booking::query()->whereHas('route', fn (Builder $route) => $route->where('driver_id', $user->id))->with(['rider', 'rating']),
            SpecialRequest::query()->whereHas('acceptedOffer', fn (Builder $offer) => $offer->where('driver_id', $user->id))->with(['rider', 'rating', 'acceptedOffer']),
            fn (Booking|SpecialRequest $trip): array => $this->tripForDriver($trip),
        );

        $streetEarned = (float) StreetPassenger::query()->where('driver_id', $user->id)->sum('paid_ils');

        return response()->json([
            'ok' => true,
            'stats' => [
                'total_completed_trips' => $total,
                'total_earned_ils' => $fares + $streetEarned,
                'street_ils' => $streetEarned,
                'average_rating' => $user->average_rating,
                'ratings_count' => $user->ratings_count,
            ],
            ...$paging,
            'trips' => $trips,
        ]);
    }

    /**
     * Finished bookings and special trips in one list, the newest first. The database counts and sorts them, so that only
     * the trips of the page that was asked for are loaded. Without a page in the address, the answer holds every trip.
     *
     * @param  Builder<Booking>  $bookings
     * @param  Builder<SpecialRequest>  $specialRequests
     * @param  callable(Booking|SpecialRequest): array<string, mixed>  $format
     * @return array{int, float, array<string, int|null>, Collection<int, array<string, mixed>>}
     */
    private function finishedTrips(Request $request, Builder $bookings, Builder $specialRequests, callable $format): array
    {
        $bookings->where('status', 'completed');
        $specialRequests->where('status', 'completed');

        $agreedPrice = SpecialOffer::query()->select('price_ils')->whereColumn('special_offers.id', 'special_requests.accepted_offer_id');
        $all = DB::query()->fromSub(
            $bookings->clone()->toBase()->selectRaw("'line' as trip_type, id, updated_at as completed_at, fare_ils")
                ->unionAll($specialRequests->clone()->toBase()->selectRaw("'special' as trip_type, id, updated_at as completed_at")->selectSub($agreedPrice, 'fare_ils')),
            'trips',
        );

        $totals = $all->clone()->selectRaw('count(*) as number, coalesce(sum(fare_ils), 0) as fares')->first();
        $sorted = $all->clone()->orderByDesc('completed_at')->orderBy('trip_type')->orderBy('id');
        $paging = [];

        if ($request->has('page')) {
            $page = $this->pageNumber($request);
            $perPage = $this->pageSize($request, 10);
            $sorted->forPage($page, $perPage);
            $paginator = new LengthAwarePaginator($sorted->get(), (int) $totals->number, $perPage, $page);
            $paging = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ];
        }

        $rows = isset($paginator) ? $paginator->getCollection() : $sorted->get();
        $trips = [
            'line' => $bookings->findMany($rows->where('trip_type', 'line')->pluck('id'))->keyBy('id'),
            'special' => $specialRequests->findMany($rows->where('trip_type', 'special')->pluck('id'))->keyBy('id'),
        ];

        return [
            (int) $totals->number,
            (float) $totals->fares,
            $paging,
            $rows->map(fn (object $row): array => $format($trips[$row->trip_type][$row->id]))->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tripForRider(Booking|SpecialRequest $trip): array
    {
        $driver = $trip instanceof Booking ? $trip->route?->driver : $trip->acceptedOffer?->driver;
        $vehicle = $driver?->vehicle;

        return [
            ...$this->trip($trip),
            'driver' => $driver ? [
                'id' => $driver->id,
                'name' => $driver->name,
                'rating' => $driver->average_rating,
            ] : null,
            'vehicle' => $vehicle ? [
                'type' => $vehicle->type,
                'type_arabic' => $vehicle->type_arabic,
                'license_plate' => $vehicle->license_plate,
                'photo' => $vehicle->photos[0] ?? ($trip instanceof Booking ? '/images/sample-ajala.svg' : '/images/sample-car.svg'),
            ] : null,
            'rating' => $trip->rating ? ['id' => $trip->rating->id, ...$this->rating($trip->rating)] : null,
            'can_rate' => $trip->rating === null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tripForDriver(Booking|SpecialRequest $trip): array
    {
        return [
            ...$this->trip($trip),
            'rider_name' => $trip->rider->name,
            'rating' => $trip->rating ? $this->rating($trip->rating) : null,
        ];
    }

    /**
     * What riders and drivers both see.
     *
     * @return array<string, mixed>
     */
    private function trip(Booking|SpecialRequest $trip): array
    {
        $isLine = $trip instanceof Booking;

        return [
            'id' => $trip->id,
            'trip_type' => $isLine ? 'line' : 'special',
            'type_arabic' => $isLine ? 'خط سير منتظم' : 'مشوار خاص (مراسلة)',
            'origin' => $isLine ? $trip->pickup_stop : $trip->origin_name,
            'destination' => $isLine ? $trip->dropoff_stop : $trip->destination_name,
            'seats' => $isLine ? $trip->seats : $trip->seats_needed,
            'fare_ils' => (float) ($isLine ? $trip->fare_ils : $trip->acceptedOffer?->price_ils),
            'completed_at' => $trip->updated_at->toISOString(),
            'date_arabic' => GazaTime::at($trip->updated_at)->format('Y-m-d H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rating(TripRating $rating): array
    {
        return [
            'rating' => $rating->rating,
            'comment' => $rating->comment,
            'created_at' => $rating->created_at->toISOString(),
        ];
    }
}
