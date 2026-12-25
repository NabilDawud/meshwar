<?php

namespace App\Http\Controllers\Rides;

use App\Http\Controllers\Controller;
use App\Models\DriverRoute;
use App\Services\DemoCars;
use App\Services\GazetteerService;
use App\Services\TripPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            'time' => ['nullable', 'string', 'max:5'],
        ]);

        $from = $question['from'] ?? '';
        $to = $question['to'] ?? '';
        $closed = $gazetteer->closedReason($from, $to);

        $result = $closed === null
            ? $planner->plan($from, $to, $question['time'] ?? null)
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
        $routes = DriverRoute::query()
            ->openToRiders()
            ->with(['driver.vehicle'])
            ->get()
            ->map(function ($route) {
                $vehicle = $route->driver?->vehicle;

                return [
                    'id' => $route->id,
                    'name' => $route->name,
                    'departure_time' => $route->first_trip_time,
                    'status' => $route->status,
                    'vehicle' => [
                        'type' => $vehicle?->type ?? 'ajala',
                        'type_arabic' => $vehicle?->type_arabic ?? 'عجلة',
                        'seat_count' => $vehicle?->seat_count ?? 10,
                        'photo' => $vehicle?->photos[0] ?? '/images/sample-ajala.svg',
                        'driver_name' => $route->driver?->name ?? 'سائق مشوار',
                    ],
                    'stops' => $route->stops ?? [],
                ];
            });

        $payload = [
            'ok' => true,
            'count' => $routes->count(),
            'routes' => $routes,
            'demo_routes' => $demo->forRiders(),
        ];

        // Arabic as plain text takes a third of the space of its codes
        $response = response()->json($payload, options: JSON_UNESCAPED_UNICODE);

        return $response->header('X-Payload-Bytes', (string) strlen((string) $response->getContent()));
    }
}
