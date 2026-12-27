<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\DriverRoute;
use App\Notifications\MishwarNotification;

class RouteDriftService
{
    /**
     * Buffer distance in meters beyond which a vehicle is considered drifting off-corridor.
     */
    protected const DRIFT_BUFFER_METERS = 1000.0;

    protected const METERS_PER_DEGREE = 111320;

    /**
     * A phone may send the same GPS point again for this long, when the driver taps the button twice.
     */
    protected const SAME_POINT_SECONDS = 10;

    /**
     * Save where a vehicle on a live trip is now, and tell its riders when it has really left its route.
     *
     * One position off the route may be a GPS error, and a driver may start the trip on the way to the first stop. So
     * riders only hear about a vehicle that was on its route and then sent two positions in a row away from it.
     */
    public function follow(DriverRoute $route, float $lat, float $lng): void
    {
        $wasOnRoute = $route->hasLivePosition() && ! $this->checkDrift($route)['drifting'];

        $route->update([
            'last_latitude' => $lat,
            'last_longitude' => $lng,
            'last_landmark' => $this->nearestStopName($route, $lat, $lng),
            'is_trip_active' => true,
            'last_position_at' => now(),
        ]);

        if (! $this->checkDrift($route)['drifting']) {
            return;
        }

        if ($wasOnRoute) {
            $route->update(['left_route_at' => now()]);
        } elseif ($route->left_route_at?->isBefore(now()->subSeconds(self::SAME_POINT_SECONDS))) {
            $this->tellRidersOfToday($route);
        }
    }

    /**
     * Check if a route's vehicle has drifted from the line between one stop and the next.
     *
     * @return array{drifting: bool, distance_meters: float, alert?: string}
     */
    public function checkDrift(DriverRoute $route): array
    {
        $points = $route->hasLivePosition()
            ? array_values($this->metersToStops($route, $route->last_latitude, $route->last_longitude))
            : [];

        if ($points === []) {
            return [
                'drifting' => false,
                'distance_meters' => 0.0,
            ];
        }

        $distance = hypot(...$points[0]);

        foreach (array_slice($points, 1) as $index => $end) {
            $distance = min($distance, $this->metersToLine($points[$index], $end));
        }

        $result = [
            'drifting' => $distance > self::DRIFT_BUFFER_METERS,
            'distance_meters' => round($distance, 1),
        ];

        if ($result['drifting']) {
            $result['alert'] = 'المركبة غيرت مسارها حالياً — اضغط للاتصال بالسائق';
        }

        return $result;
    }

    /**
     * Every rider with a booking for today hears it once, however often the vehicle leaves its route.
     */
    private function tellRidersOfToday(DriverRoute $route): void
    {
        $bookings = Booking::query()
            ->with('rider')
            ->where('route_id', $route->id)
            ->takingSeats()
            ->onDay(GazaTime::today())
            ->get();

        foreach ($bookings as $booking) {
            $wasTold = $booking->rider->notifications()
                ->where('data->extra->event', 'left_route')
                ->where('data->extra->booking_id', $booking->id)
                ->exists();

            if ($wasTold) {
                continue;
            }

            $booking->rider->notify(new MishwarNotification(
                title: 'المركبة ابتعدت عن خطها',
                message: "ابتعدت مركبة السائق {$route->driver->name} عن خط «{$route->name}». اتصل بالسائق من صفحة حجوزاتك لتتأكد من رحلتك.",
                type: 'location',
                icon: 'warn',
                actionUrl: route('rider.bookings'),
                extra: ['booking_id' => $booking->id, 'event' => 'left_route'],
                phoneUntil: now()->addHour(),
            ));
        }
    }

    /**
     * The stop of a route that is nearest to a vehicle or to a rider who shares where they are.
     */
    public function nearestStopName(DriverRoute $route, float $lat, float $lng): ?string
    {
        $distances = array_map(fn (array $meters): float => hypot(...$meters), $this->metersToStops($route, $lat, $lng));

        return $distances === [] ? null : $route->stops[array_search(min($distances), $distances)]['name'];
    }

    /**
     * How far every stop is from the vehicle, in meters to the east and to the north. Gaza is small enough to count
     * as flat.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    private function metersToStops(DriverRoute $route, float $lat, float $lng): array
    {
        return array_map(
            fn (array $stop): array => [
                ($stop['lng'] - $lng) * self::METERS_PER_DEGREE * cos(deg2rad($lat)),
                ($stop['lat'] - $lat) * self::METERS_PER_DEGREE,
            ],
            array_filter($route->stops, fn (array $stop): bool => ! empty($stop['lat']) && ! empty($stop['lng'])),
        );
    }

    /**
     * How far the vehicle is from the straight line between two stops.
     *
     * @param  array{0: float, 1: float}  $start
     * @param  array{0: float, 1: float}  $end
     */
    private function metersToLine(array $start, array $end): float
    {
        [$x, $y] = $start;
        [$east, $north] = [$end[0] - $x, $end[1] - $y];
        $length = $east ** 2 + $north ** 2;
        $along = $length > 0 ? max(0, min(1, -($x * $east + $y * $north) / $length)) : 0;

        return hypot($x + $along * $east, $y + $along * $north);
    }
}
