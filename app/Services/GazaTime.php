<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Which day and time it is for people in Gaza. The server and everything saved keep UTC.
 */
class GazaTime
{
    private const string ZONE = 'Asia/Gaza';

    public static function now(): Carbon
    {
        return now(self::ZONE);
    }

    /**
     * Today in Gaza, at midnight in the server's own time zone. Saved days are read the same way, so the two can be compared.
     */
    public static function today(): Carbon
    {
        return Carbon::parse(self::now()->toDateString());
    }

    public static function isToday(CarbonInterface $day): bool
    {
        return $day->toDateString() === self::now()->toDateString();
    }

    /**
     * The moment a saved day ends in Gaza.
     */
    public static function endOf(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString(), self::ZONE)->endOfDay();
    }

    /**
     * A saved moment as the clock in Gaza showed it.
     */
    public static function at(CarbonInterface $moment): CarbonInterface
    {
        return $moment->copy()->timezone(self::ZONE);
    }
}
