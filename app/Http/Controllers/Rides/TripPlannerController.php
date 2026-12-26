<?php

namespace App\Http\Controllers\Rides;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\Vehicle;
use App\Services\DemoCars;
use App\Services\GazaTime;
use App\Services\GazetteerService;
use App\Services\TripPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class TripPlannerController extends Controller
{
    /**
     * Plan a trip across Gaza transit network using deterministic graph search.
     * Fully accessible to guests and riders without authentication.
     */
    public function plan(Request $request, TripPlannerService $planner, GazetteerService $gazetteer, DemoCars $demo): JsonResponse
    {
        $question = $request->validate([
            'from' => ['nullable', 'string', 'max:150'],
            'to' => ['nullable', 'string', 'max:150'],
            'date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.GazaTime::today()->toDateString(), 'before_or_equal:'.GazaTime::today()->addDays(Booking::MAX_DAYS_AHEAD)->toDateString()],
            'time' => ['nullable', 'date_format:H:i'],
        ], [
            'date.date_format' => 'اختر يوماً صحيحاً.',
            'date.after_or_equal' => 'مضى هذا اليوم. اختر اليوم أو يوماً بعده.',
            'date.before_or_equal' => 'يمكنك التخطيط حتى '.Booking::MAX_DAYS_AHEAD.' يوماً من اليوم. اختر يوماً أقرب.',
            'time.date_format' => 'اختر وقتاً صحيحاً، مثل 14:30.',
        ]);

        $from = $question['from'] ?? '';
        $to = $question['to'] ?? '';
        $closed = $gazetteer->closedReason($from, $to);

        $result = $closed === null
            ? $planner->plan($from, $to, $question['time'] ?? null, day: isset($question['date']) ? Carbon::parse($question['date']) : null)
            : ['ok' => true, 'found' => false, 'message' => "{$closed} اختر محطة أخرى.", 'itineraries' => []];

        if (! $result['found']) {
            $result['demo_trips'] = $demo->trips($from, $to);
        }

        $payloadBytes = strlen(json_encode($result));

        return response()->json($result)
            ->header('X-Payload-Bytes', (string) $payloadBytes);
    }

    /**
     * Return lightweight route graph for client-side offline pathfinding in browser.
     * Strict byte budget (< 10 KB).
     */
    public function graph(DemoCars $demo): JsonResponse
    {
        $today = GazaTime::today();
        $routes = [];

        foreach (Vehicle::query()->openToRiders()->with(['driver.driverRoutes', 'driver.schedules'])->orderBy('id')->get() as $vehicle) {
            foreach (range(0, 6) as $dayOfWeek) {
                $route = $vehicle->driver->routeOn($dayOfWeek)?->setRelation('driver', $vehicle->driver);

                if (! $route?->hasTrip()) {
                    continue;
                }

                $hours = array_values($route->hoursOn($dayOfWeek));
                $runsToday = $dayOfWeek === $today->dayOfWeek && $vehicle->whyNotRunning($route, $today) === null;
                $runsWeekly = $vehicle->driver->worksOn($dayOfWeek);

                if (! $runsToday && ! $runsWeekly) {
                    continue;
                }

                $routes[$route->id] ??= $this->forPhone($route, $vehicle);

                if ($runsWeekly) {
                    $routes[$route->id]['week'][$dayOfWeek] = $hours;
                }

                if ($runsToday) {
                    $routes[$route->id]['today'] = $hours;
                }
            }
        }

        $payload = [
            'ok' => true,
            'day' => $today->toDateString(),
            'count' => count($routes),
            'routes' => collect($routes)->sortKeys()->values(),
            'demo_routes' => $demo->forRiders(),
        ];

        // Arabic as plain text takes a third of the space of its codes
        $response = response()->json($payload, options: JSON_UNESCAPED_UNICODE);

        return $response->header('X-Payload-Bytes', (string) strlen((string) $response->getContent()));
    }

    /**
     * A route as the planner on the phone needs it. The hours are a first and a last trip: `today` for the day the phone
     * saves it, and `week` for every other day, from Sunday on. An empty day means that the vehicle doesn't run.
     *
     * @return array<string, mixed>
     */
    private function forPhone(DriverRoute $route, Vehicle $vehicle): array
    {
        return [
            'id' => $route->id,
            'name' => $route->name,
            'is_two_way' => $route->isTwoWay(),
            'vehicle' => [
                'type_arabic' => $vehicle->type_arabic,
                'driver_name' => $vehicle->driver->name,
            ],
            'stops' => array_map(fn (array $stop): array => Arr::only($stop, ['name', 'status', 'fare_from_start', 'closed_on_the_way']), $route->stopsWithDanger()),
            'today' => null,
            'week' => array_fill(0, 7, null),
        ];
    }
}
