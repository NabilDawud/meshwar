<?php

namespace App\Services;

use App\Models\DriverRoute;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class TripPlannerService
{
    public function __construct(
        protected ?AiTransitAssistantService $aiAssistant = null
    ) {
        $this->aiAssistant = $aiAssistant ?? new AiTransitAssistantService;
    }

    /**
     * Plan a trip with one vehicle, or with one change between two. Only vehicles that run on that day are offered, and
     * at that time when the rider chose one.
     *
     * @param  string  $from  Origin stop name
     * @param  string  $to  Destination stop name
     * @param  string|null  $preferredTime  Optional time (HH:MM)
     * @param  Collection|null  $networkRoutes  Optional fixed routes collection for deterministic unit testing
     * @param  CarbonInterface|null  $day  The day of the trip, or today
     * @return array<string, mixed>
     */
    public function plan(string $from, string $to, ?string $preferredTime = null, ?Collection $networkRoutes = null, ?CarbonInterface $day = null): array
    {
        $from = trim($from);
        $to = trim($to);
        $day ??= GazaTime::today();

        if ($from === '' || $to === '' || $from === $to) {
            return [
                'ok' => true,
                'found' => false,
                'message' => 'يرجى اختيار نقطتي انطلاق ووصول مختلفتين',
                'itineraries' => [],
            ];
        }

        $routes = ($networkRoutes ?? $this->routesOn($day))
            ->filter(fn (DriverRoute $route): bool => $preferredTime === null || $route->runsAt($day->dayOfWeek, $preferredTime));

        // Each route with its stops, and where on it the trip starts and ends
        $lines = $routes->map(fn (DriverRoute $route): array => [
            'route' => $route,
            'stops' => $route->stopsWithDanger(),
            'from' => $route->findStopMatch($from)['index'] ?? null,
            'to' => $route->findStopMatch($to)['index'] ?? null,
        ]);

        $itineraries = [...$this->findDirectRoutes($lines, $day), ...$this->findTransferRoutes($lines, $day)];

        if (empty($itineraries)) {
            return [
                'ok' => true,
                'found' => false,
                'message' => 'لا يوجد مسار متاح بين هاتين النقطتين في هذا الموعد. جرّب يوماً أو وقتاً آخر.',
                'from' => $from,
                'to' => $to,
                'itineraries' => [],
            ];
        }

        // Direct trips first, then the cheapest. An unknown fare is not a cheap one.
        usort($itineraries, fn (array $a, array $b): int => [$a['transfers'], $a['total_fare_ils'] ?: INF] <=> [$b['transfers'], $b['total_fare_ils'] ?: INF]);

        // Add optional AI advice to top itinerary if enabled. It gets the names of our stops, never the visitor's own text.
        $topItinerary = $itineraries[0];
        $aiAdvice = $this->aiAssistant->generateAdvice(
            $topItinerary,
            $topItinerary['from_stop'] ?? $topItinerary['leg_1']['from'],
            $topItinerary['to_stop'] ?? $topItinerary['leg_2']['to'],
        );

        return [
            'ok' => true,
            'found' => true,
            'from' => $from,
            'to' => $to,
            'count' => count($itineraries),
            'ai_advice' => $aiAdvice,
            'itineraries' => $itineraries,
        ];
    }

    /**
     * The route of every vehicle that runs on a day.
     *
     * @return Collection<int, DriverRoute>
     */
    private function routesOn(CarbonInterface $day): Collection
    {
        return Vehicle::runningOn($day)->toBase()->map(
            fn (Vehicle $vehicle): DriverRoute => $vehicle->resolved_route->setRelation('driver', $vehicle->driver->setRelation('vehicle', $vehicle)),
        );
    }

    /**
     * Find direct non-transfer routes between origin and destination.
     *
     * @param  Collection<int, array{route: DriverRoute, stops: list<array<string, mixed>>, from: ?int, to: ?int}>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function findDirectRoutes(Collection $lines, CarbonInterface $day): array
    {
        $results = [];

        foreach ($lines as $line) {
            $route = $line['route'];
            $stops = $this->ride($line, $line['from'], $line['to']);

            if ($stops === null) {
                continue;
            }

            $results[] = [
                'id' => 'direct_'.$route->id,
                'type' => 'direct',
                'transfers' => 0,
                'total_fare_ils' => SegmentFares::between($stops[0], end($stops)),
                'route_id' => $route->id,
                'route_name' => $route->name,
                'vehicle' => $this->formatVehicleData($route, $day),
                ...$this->hours($route, $day),
                'from_stop' => $stops[0]['name'],
                'to_stop' => end($stops)['name'],
                'intermediate_stops_count' => count($stops) - 2,
                'stops' => $stops,
            ];
        }

        return $results;
    }

    /**
     * Find trips with one change between two vehicles that run at the same time. A pair is left out when one of the two
     * goes all the way.
     *
     * @param  Collection<int, array{route: DriverRoute, stops: list<array<string, mixed>>, from: ?int, to: ?int}>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function findTransferRoutes(Collection $lines, CarbonInterface $day): array
    {
        $results = [];
        $goesAllTheWay = fn (array $line): bool => $this->ride($line, $line['from'], $line['to']) !== null;
        $firsts = $lines->whereNotNull('from')->reject($goesAllTheWay);
        $seconds = $lines->whereNotNull('to')->reject($goesAllTheWay);

        foreach ($firsts as $first) {
            foreach ($seconds as $second) {
                [$route1, $route2] = [$first['route'], $second['route']];

                if ($route1 === $route2 || ! $this->runTogether($route1, $route2, $day)) {
                    continue;
                }

                $legs = $this->shortestChange($first, $second);

                if ($legs === null) {
                    continue;
                }

                [$leg1, $leg2] = [$this->formatLeg($route1, $legs[0], $day), $this->formatLeg($route2, $legs[1], $day)];

                $results[] = [
                    'id' => 'transfer_'.$route1->id.'_'.$route2->id,
                    'type' => 'one_transfer',
                    'transfers' => 1,
                    // With one leg unknown, so is the whole trip
                    'total_fare_ils' => $leg1['fare_ils'] > 0 && $leg2['fare_ils'] > 0 ? round($leg1['fare_ils'] + $leg2['fare_ils'], 2) : 0.0,
                    'transfer_junction' => $leg1['to'],
                    // Drivers only say when their first and last trip leave, never when they reach a stop on the way
                    'transfer_wait_arabic' => 'مدة الانتظار غير معروفة',
                    'leg_1' => $leg1,
                    'leg_2' => $leg2,
                ];
            }
        }

        return $results;
    }

    /**
     * The stops of both rides, with the change that passes the fewest stops, or null when the two routes don't meet.
     *
     * @param  array{route: DriverRoute, stops: list<array<string, mixed>>, from: ?int, to: ?int}  $first
     * @param  array{route: DriverRoute, stops: list<array<string, mixed>>, from: ?int, to: ?int}  $second
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}|null
     */
    private function shortestChange(array $first, array $second): ?array
    {
        $best = null;

        foreach (array_intersect(array_column($first['stops'], 'name'), array_column($second['stops'], 'name')) as $index => $name) {
            $leg1 = $this->ride($first, $first['from'], $index);
            $leg2 = $this->ride($second, array_search($name, array_column($second['stops'], 'name'), true), $second['to']);

            if ($leg1 && $leg2 && ($best === null || count($leg1) + count($leg2) < count($best[0]) + count($best[1]))) {
                $best = [$leg1, $leg2];
            }
        }

        return $best;
    }

    /**
     * The stops from one place on a route to another, in the order the rider passes them, or null when the vehicle
     * doesn't go that way.
     *
     * @param  array{route: DriverRoute, stops: list<array<string, mixed>>, from: ?int, to: ?int}  $line
     * @return list<array<string, mixed>>|null
     */
    private function ride(array $line, ?int $from, ?int $to): ?array
    {
        if ($from === null || $to === null || $from === $to || ($from > $to && ! $line['route']->isTwoWay())) {
            return null;
        }

        $stops = array_slice($line['stops'], min($from, $to), abs($to - $from) + 1);
        // What the way to this stop passes lies outside the ride
        unset($stops[0]['closed_on_the_way']);

        return $from < $to ? $stops : array_reverse($stops);
    }

    /**
     * Whether both vehicles are on the road at some moment of the day: one of them already is when the other one starts.
     */
    private function runTogether(DriverRoute $route1, DriverRoute $route2, CarbonInterface $day): bool
    {
        $weekday = $day->dayOfWeek;

        return $route1->runsAt($weekday, $route2->hoursOn($weekday)['start_time'])
            || $route2->runsAt($weekday, $route1->hoursOn($weekday)['start_time']);
    }

    /**
     * @param  list<array<string, mixed>>  $stops
     * @return array<string, mixed>
     */
    private function formatLeg(DriverRoute $route, array $stops, CarbonInterface $day): array
    {
        return [
            'route_id' => $route->id,
            'route_name' => $route->name,
            'vehicle' => $this->formatVehicleData($route, $day),
            ...$this->hours($route, $day),
            'from' => $stops[0]['name'],
            'to' => end($stops)['name'],
            'fare_ils' => SegmentFares::between($stops[0], end($stops)),
            'stops' => $stops,
        ];
    }

    /**
     * @return array{departure_time: string, last_trip_time: ?string}
     */
    private function hours(DriverRoute $route, CarbonInterface $day): array
    {
        $hours = $route->hoursOn($day->dayOfWeek);

        return ['departure_time' => $hours['start_time'], 'last_trip_time' => $hours['end_time']];
    }

    /**
     * What riders see of the vehicle. A detail the driver never gave stays empty.
     *
     * @return array<string, mixed>
     */
    protected function formatVehicleData(DriverRoute $route, CarbonInterface $day): array
    {
        $vehicle = $route->driver->vehicle;
        $isLive = GazaTime::isToday($day) && $route->hasLivePosition();

        return [
            'type' => $vehicle->type,
            'type_arabic' => $vehicle->type_arabic,
            'seat_count' => $vehicle->seat_count,
            'photo' => $vehicle->photos[0] ?? null,
            'license_plate' => $vehicle->license_plate,
            'driver_name' => $route->driver->name,
            'is_trip_active' => $isLive,
            'last_landmark' => $isLive ? $route->last_landmark : null,
            'position_age_arabic' => $isLive ? $route->position_age_arabic : null,
        ];
    }
}
