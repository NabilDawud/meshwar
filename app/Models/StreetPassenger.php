<?php

namespace App\Models;

use App\Services\GazaTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * People who got on without a booking, one entry for those who got on together. It is the driver's own record: nobody
 * else sees more of it than the number of free seats.
 */
class StreetPassenger extends Model
{
    /** A removed entry stays behind without its details, so that an older message from the phone can't bring it back. */
    use SoftDeletes;

    /**
     * These people did not give their name or number to the app themselves, so both are only kept for a while.
     */
    public const int CONTACT_DAYS = 30;

    /**
     * How late an entry may still arrive from a phone without internet.
     */
    public const int MAX_DAYS_LATE = 7;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'driver_id',
        'key',
        'revision',
        'travel_date',
        'seats',
        'got_off',
        'paid_ils',
        'paid_by',
        'name',
        'phone',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'got_off' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'travel_date' => 'date',
            'seats' => 'integer',
            'got_off' => 'integer',
            'paid_ils' => 'decimal:2',
        ];
    }

    /**
     * People in a vehicle now. Nobody is on board of a vehicle without a live trip.
     *
     * @param  Builder<StreetPassenger>  $query
     */
    public function scopeOnBoard(Builder $query): void
    {
        $query->whereDate('travel_date', GazaTime::today())
            ->whereColumn('got_off', '<', 'seats')
            ->whereHas('driver.driverRoutes', fn (Builder $route) => $route->onTheRoad());
    }

    /**
     * Seats they take in each vehicle, by the id of its driver. On any other day than today they take none.
     *
     * @return Collection<int, mixed>
     */
    public static function seatsByDriver(CarbonInterface $day): Collection
    {
        return GazaTime::isToday($day)
            ? static::query()->onBoard()->groupBy('driver_id')->selectRaw('driver_id, sum(seats - got_off) as taken')->pluck('taken', 'driver_id')
            : collect();
    }

    /**
     * Everybody gets off when the trip of a driver ends.
     *
     * @param  iterable<int>  $driverIds
     */
    public static function allGetOff(iterable $driverIds): void
    {
        static::query()
            ->whereIn('driver_id', $driverIds)
            ->whereColumn('got_off', '<', 'seats')
            ->update(['got_off' => DB::raw('seats')]);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }
}
