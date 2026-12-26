<?php

namespace App\Services;

/**
 * What a trip costs. A driver types the fare of each segment, from the stop before to this one, and a trip costs all the
 * segments it rides. The server adds them up once, as `fare_from_start`, so every screen only subtracts two stops.
 */
class SegmentFares
{
    /**
     * Add what the way from the first stop costs to every stop.
     *
     * @param  list<array<string, mixed>>  $stops
     * @return list<array<string, mixed>>
     */
    public static function addUp(array $stops): array
    {
        $total = 0;

        foreach ($stops as $index => $stop) {
            $typed = $stop['fare_ils'] ?? null;
            $total += is_numeric($typed) ? max(0, $typed + 0) : 0;
            $stops[$index]['fare_from_start'] = round($total, 2);
        }

        return $stops;
    }

    /**
     * Fit the fares to the stops that are left after closed ones were taken out. The way starts at the first one, which
     * costs nothing, and the way past a closed stop still costs both of its segments.
     *
     * @param  list<array<string, mixed>>  $stops
     * @return list<array<string, mixed>>
     */
    public static function closeGaps(array $stops): array
    {
        $first = $before = $stops[0]['fare_from_start'] ?? 0;

        foreach ($stops as $index => $stop) {
            $stops[$index]['fare_ils'] = round($stop['fare_from_start'] - $before, 2);
            $stops[$index]['fare_from_start'] = round($stop['fare_from_start'] - $first, 2);
            $before = $stop['fare_from_start'];
        }

        return $stops;
    }

    /**
     * What one seat costs between two stops, the same in both directions. 0 means that the driver never typed a fare.
     *
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    public static function between(array $from, array $to): float
    {
        return round(abs($to['fare_from_start'] - $from['fare_from_start']), 2);
    }
}
