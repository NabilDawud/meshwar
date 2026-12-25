<?php

namespace App\Http\Controllers\Rides;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\DemoCars;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class ActiveVehicleController extends Controller
{
    /**
     * What changes while people look at the list. The rest of a vehicle only changes when its driver edits it.
     */
    private const array LIVE_FIELDS = [
        'free_seats',
        'status',
        'status_arabic',
        'is_trip_active',
        'active_direction',
        'active_direction_arabic',
        'direction_match',
        'direction_match_arabic',
        'last_latitude',
        'last_longitude',
        'last_landmark',
        'last_position_at',
        'position_age_minutes',
        'position_age_arabic',
    ];

    /**
     * Ultra-lightweight endpoint for MapLibre map pins.
     * Returns only essential coordinates, type, and age for every vehicle on a live trip (< 5 KB gzipped).
     */
    public function mapPins(Request $request): JsonResponse
    {
        $bookedSeatsByRoute = $this->bookedSeatsByRoute(today());

        $pins = $this->vehiclesOnTheMap()
            ->map(function (Vehicle $vehicle) use ($bookedSeatsByRoute) {
                $route = $vehicle->driver->todaysRoute();
                $freeSeats = max(0, (int) $vehicle->seat_count - (int) ($bookedSeatsByRoute[$route->id] ?? 0));

                return [
                    'vehicle_id' => $vehicle->id,
                    'lat' => round($route->last_latitude, 5),
                    'lng' => round($route->last_longitude, 5),
                    'vehicle_type' => $vehicle->type,
                    'vehicle_type_arabic' => $vehicle->type_arabic,
                    'free_seats' => $freeSeats,
                    'route_name' => $route->name,
                    'last_landmark' => $route->last_landmark,
                    'position_age_arabic' => $route->position_age_arabic,
                ];
            })
            ->values();

        return response()->json([
            'ok' => true,
            'count' => $pins->count(),
            'pins' => $pins,
        ]);
    }

    /**
     * Real vehicles on a live trip, newest first.
     *
     * @return Collection<int, Vehicle>
     */
    private function vehiclesOnTheMap(): Collection
    {
        return Vehicle::query()
            ->select(['id', 'driver_id', 'type', 'seat_count', 'status'])
            ->openToRiders()
            ->with(['driver.driverRoutes', 'driver.schedules'])
            ->orderBy('id', 'desc')
            ->get()
            ->filter(function (Vehicle $vehicle) {
                $driver = $vehicle->driver;
                if (! $driver) {
                    return false;
                }
                $route = $driver->todaysRoute();

                return $route && in_array($route->status, ['on_route', 'temporary_route']) && $route->hasLivePosition() && $route->hasTrip();
            });
    }

    /**
     * Seats booked on each route for one day, in a single query. A booking without a date counts for today.
     *
     * @return Collection<int, mixed>
     */
    private function bookedSeatsByRoute(CarbonInterface $day): Collection
    {
        return Booking::query()
            ->where('status', 'confirmed')
            ->where(fn (Builder $query) => $query
                ->whereDate('travel_date', $day)
                ->when($day->isToday(), fn (Builder $query) => $query->orWhereNull('travel_date')))
            ->groupBy('route_id')
            ->selectRaw('route_id, sum(seats) as total_booked')
            ->pluck('total_booked', 'route_id');
    }

    /**
     * Search and list active transit vehicles for riders and guests.
     * Supports latest-first sorting and native Laravel pagination.
     */
    public function index(Request $request, DemoCars $demo): JsonResponse
    {
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        $time = trim((string) $request->query('time', ''));
        $sameDirectionOnly = $request->boolean('same_direction_only', false);

        $dateParam = trim((string) $request->query('date', ''));
        $targetDate = $dateParam !== '' ? $dateParam : today()->toDateString();
        try {
            $parsedDate = Carbon::parse($targetDate);
        } catch (\Exception $e) {
            $parsedDate = today();
            $targetDate = $parsedDate->toDateString();
        }
        $dayOfWeek = $parsedDate->dayOfWeek; // 0=Sun, 1=Mon, ..., 6=Sat
        $isToday = $parsedDate->isToday();
        $isFutureDate = $parsedDate->isAfter(today());

        // Load active vehicles
        $vehiclesQuery = Vehicle::query()
            ->openToRiders();

        if ($isToday) {
            $vehiclesQuery->whereHas('driver.driverRoutes', function ($q) {
                $q->whereIn('status', ['on_route', 'temporary_route']);
            });
        }

        $bookedSeatsByRoute = $this->bookedSeatsByRoute($parsedDate);

        $available = $vehiclesQuery
            ->with(['driver.driverRoutes', 'driver.schedules', 'driver.ratingsReceived'])
            ->orderBy('id', 'asc')
            ->get()
            ->filter(function (Vehicle $vehicle) use ($dayOfWeek, $isToday) {
                $driver = $vehicle->driver;
                if (! $driver) {
                    return false;
                }

                $schedule = $driver->schedules->firstWhere('day_of_week', $dayOfWeek);
                $route = $driver->routeOn($dayOfWeek);

                if (! $route) {
                    return false;
                }

                // Starting a trip on a day off means that the driver works after all
                if (! $driver->worksOn($dayOfWeek) && ! ($isToday && $route->hasLivePosition())) {
                    return false;
                }

                // For TODAY: route must be active on the road ('on_route' or 'temporary_route')
                if ($isToday && ! in_array($route->status, ['on_route', 'temporary_route'])) {
                    return false;
                }

                if (! $route->hasTrip()) {
                    return false;
                }

                $vehicle->resolved_route = $route;
                $vehicle->operating_window = [
                    'start_time' => $schedule?->start_time ?? $route->first_trip_time ?? '07:00',
                    'end_time' => $schedule?->end_time ?? '16:00',
                ];

                return true;
            });

        // Real cars come first: a single one on that day hides every demo car, whatever the search is
        $demoVehicles = $available->isEmpty() ? $demo->forRiders($from, $to) : collect();

        $filtered = $available
            ->filter(function (Vehicle $vehicle) use ($from, $to, $time, $sameDirectionOnly, $targetDate, $isFutureDate, $bookedSeatsByRoute) {
                $route = $vehicle->resolved_route;
                ['start_time' => $startTime, 'end_time' => $endTime] = $vehicle->operating_window;

                $vehicle->rating_score = $this->calculateDriverRatingScore($vehicle->driver);

                $fromMatch = null;
                $toMatch = null;

                // Filter by 'from' if specified
                if ($from !== '') {
                    $fromMatch = $route->findStopMatch($from);
                    if (! $fromMatch) {
                        return false;
                    }
                }

                // Filter by 'to' if specified
                if ($to !== '') {
                    $toMatch = $route->findStopMatch($to);
                    if (! $toMatch) {
                        return false;
                    }
                }

                // Calculate directional matching when both from and to are specified
                if ($from !== '' && $to !== '' && $fromMatch && $toMatch) {
                    $fromIdx = $fromMatch['index'];
                    $toIdx = $toMatch['index'];
                    $riderDirection = ($fromIdx <= $toIdx) ? 'outbound' : 'return';

                    // One-way routes cannot be searched in reverse return direction
                    if ($riderDirection === 'return' && ! $route->isTwoWay()) {
                        return false;
                    }

                    $driverDirection = $route->active_direction ?? 'outbound';
                    $isDirectionMatch = ($driverDirection === $riderDirection);

                    // If same_direction_only is requested, exclude return leg
                    if ($sameDirectionOnly && ! $isDirectionMatch) {
                        return false;
                    }

                    $vehicle->direction_match = $isDirectionMatch ? 'active' : 'return_leg';
                    $vehicle->direction_match_arabic = $isDirectionMatch ? 'متجه لوجهتك الآن' : 'على خط العودة';
                    $vehicle->segment_fare_ils = $route->calculateSegmentFare($from, $to, 1);
                    $vehicle->match_priority = $isDirectionMatch ? 0 : 1;
                } else {
                    $vehicle->direction_match = 'active';
                    $vehicle->direction_match_arabic = 'متجه لوجهتك الآن';
                    $vehicle->segment_fare_ils = $route->calculateSegmentFare($from ?: null, $to ?: null, 1);
                    $vehicle->match_priority = 0;
                }

                // Filter by operating time window if specified
                if ($time !== '') {
                    $normTime = strlen($time) === 4 && substr($time, 1, 1) === ':' ? '0'.$time : $time;
                    $normStart = strlen($startTime) === 4 && substr($startTime, 1, 1) === ':' ? '0'.$startTime : $startTime;
                    $normEnd = strlen($endTime) === 4 && substr($endTime, 1, 1) === ':' ? '0'.$endTime : $endTime;

                    if ($normStart <= $normEnd) {
                        $inWindow = ($normTime >= $normStart && $normTime <= $normEnd);
                    } else {
                        // Overnight shift e.g. 22:00 -> 04:00
                        $inWindow = ($normTime >= $normStart || $normTime <= $normEnd);
                    }

                    if (! $inWindow) {
                        return false;
                    }
                }

                // Date-scoped seat inventory resolved in O(1) from bulk pre-aggregation
                $bookedSeats = (int) ($bookedSeatsByRoute[$route->id] ?? 0);
                $freeSeats = max(0, (int) $vehicle->seat_count - $bookedSeats);

                $vehicle->target_date = $targetDate;
                $vehicle->is_future_date = $isFutureDate;
                $vehicle->free_seats = $freeSeats;

                return true;
            })
            ->sort(function (Vehicle $a, Vehicle $b) {
                // 1. Directional Match Priority (0 = active/same direction, 1 = return leg)
                $dirA = $a->match_priority ?? 0;
                $dirB = $b->match_priority ?? 0;
                if ($dirA !== $dirB) {
                    return $dirA <=> $dirB;
                }

                // 2. Rating Quality Score (Higher rating first: DESC)
                $ratingA = $a->rating_score ?? 0.0;
                $ratingB = $b->rating_score ?? 0.0;
                if (abs($ratingA - $ratingB) > 0.05) {
                    return $ratingB <=> $ratingA;
                }

                // 3. Seniority / Loyalty (Oldest registered driver first: driver_id ASC)
                $driverIdA = (int) ($a->driver_id ?? $a->driver?->id ?? 0);
                $driverIdB = (int) ($b->driver_id ?? $b->driver?->id ?? 0);
                if ($driverIdA !== $driverIdB) {
                    return $driverIdA <=> $driverIdB;
                }

                // 4. Tie-breaker: vehicle id ASC
                return $a->id <=> $b->id;
            })
            ->values();

        // Native Laravel pagination when page is requested (only map the current page slice for maximum speed)
        if ($request->has('page')) {
            $page = max(1, (int) $request->query('page', 1));
            $perPage = $this->pageSize($request, 10);

            $pageItems = $filtered->forPage($page, $perPage)->values()->map(fn (Vehicle $v) => $this->formatVehicle($v));

            $paginated = new LengthAwarePaginator(
                $pageItems,
                $filtered->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            return $this->answer($request, [
                'ok' => true,
                'count' => $paginated->count(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
                'vehicles' => $paginated->values(),
                'demo_vehicles' => $demoVehicles,
            ]);
        }

        $allVehicles = $filtered->map(fn (Vehicle $v) => $this->formatVehicle($v));

        return $this->answer($request, [
            'ok' => true,
            'count' => $allVehicles->count(),
            'vehicles' => $allVehicles,
            'demo_vehicles' => $demoVehicles,
        ]);
    }

    /**
     * The whole list, or only its live fields for a phone that already has the rest. `version` changes with everything
     * that isn't live, so that phone knows when it has to ask for the whole list again.
     *
     * @param  array<string, mixed>  $list
     */
    private function answer(Request $request, array $list): JsonResponse
    {
        $vehicles = collect($list['vehicles']);
        $unchanging = [...$list, 'vehicles' => $vehicles->map(fn (array $vehicle): array => Arr::except($vehicle, self::LIVE_FIELDS))];
        $version = hash('xxh32', (string) json_encode($unchanging));

        $payload = $request->boolean('live_only')
            ? ['ok' => true, 'version' => $version, 'vehicles' => $vehicles->map(fn (array $vehicle): array => Arr::only($vehicle, ['vehicle_id', ...self::LIVE_FIELDS]))]
            : [...$list, 'version' => $version];

        // Arabic as plain text takes a third of the space of its codes
        $response = response()->json($payload, options: JSON_UNESCAPED_UNICODE);

        return $response->header('X-Payload-Bytes', (string) strlen((string) $response->getContent()));
    }

    /**
     * Format a vehicle model into its API representation.
     */
    private function formatVehicle(Vehicle $vehicle): array
    {
        $driver = $vehicle->driver;
        $route = $vehicle->resolved_route ?? $driver->driverRoute ?? $driver->driverRoutes?->first();

        $freeSeats = $vehicle->free_seats ?? (int) $vehicle->seat_count;
        $isFutureDate = (bool) ($vehicle->is_future_date ?? false);
        $isLive = ! $isFutureDate && $route->hasLivePosition();

        $ratings = $driver->relationLoaded('ratingsReceived')
            ? $driver->ratingsReceived
            : $driver->ratingsReceived();
        $ratingsCount = $ratings ? $ratings->count() : 0;
        $avgRating = $ratingsCount > 0 ? round((float) ($ratings->avg('rating') ?? 0.0), 1) : 0.0;

        return [
            'vehicle_id' => $vehicle->id,
            'route_id' => $route->id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->name,
            'rating' => $avgRating,
            'ratings_count' => $ratingsCount,
            'is_new_driver' => $ratingsCount === 0,
            'vehicle_type' => $vehicle->type,
            'vehicle_type_arabic' => $vehicle->type_arabic,
            'seat_count' => $vehicle->seat_count,
            'free_seats' => $freeSeats,
            'travel_date' => $vehicle->target_date ?? today()->toDateString(),
            'is_future_date' => $isFutureDate,
            'operating_window' => $vehicle->operating_window ?? [
                'start_time' => $route->first_trip_time ?? '07:00',
                'end_time' => '16:00',
            ],
            'photo' => $vehicle->photos[0] ?? '/images/sample-ajala.svg',
            'license_plate' => $vehicle->license_plate,
            'route_name' => $route->name,
            'start_point' => $route->start_point,
            'first_trip_time' => $route->first_trip_time,
            'status' => $route->status,
            'status_arabic' => $route->status_arabic,
            'is_trip_active' => $isLive,
            'is_two_way' => (bool) $route->isTwoWay(),
            'active_direction' => $route->active_direction ?? 'outbound',
            'active_direction_arabic' => $route->active_direction_arabic,
            'direction_match' => $vehicle->direction_match ?? 'active',
            'direction_match_arabic' => $vehicle->direction_match_arabic ?? 'متجه لوجهتك الآن',
            'segment_fare_ils' => isset($vehicle->segment_fare_ils) ? (float) $vehicle->segment_fare_ils : (float) $route->calculateSegmentFare(null, null, 1),
            'last_latitude' => $isLive ? round($route->last_latitude, 5) : null,
            'last_longitude' => $isLive ? round($route->last_longitude, 5) : null,
            'last_landmark' => $isLive ? $route->last_landmark : null,
            'last_position_at' => $isLive ? $route->last_position_at->toISOString() : null,
            'position_age_minutes' => $isLive ? $route->position_age_minutes : null,
            'position_age_arabic' => match (true) {
                $isFutureDate => 'رحلة مجدولة',
                $isLive => $route->position_age_arabic,
                default => 'غير متوفر',
            },
            'stops' => $route->stops ?? [],
        ];
    }

    /**
     * Calculate driver's quality score for ranking.
     * Established drivers are scored by average rating.
     * Newcomers (0 reviews) are assigned a fair 4.6 baseline to give them initial visibility.
     */
    private function calculateDriverRatingScore(?User $driver): float
    {
        if (! $driver) {
            return 0.0;
        }

        $ratings = $driver->relationLoaded('ratingsReceived')
            ? $driver->ratingsReceived
            : $driver->ratingsReceived();

        $count = $ratings ? $ratings->count() : 0;
        if ($count === 0) {
            return 4.6;
        }

        return round((float) ($ratings->avg('rating') ?? 0.0), 2);
    }
}
