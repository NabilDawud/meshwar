<?php

namespace App\Models;

use App\Services\GazaTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A booking of a demo car. It has a table of its own, so it never reaches a driver and never counts as a real booking.
 */
class DemoBooking extends Model
{
    use MassPrunable;

    public const int MAX_PER_DAY = 5;

    public const null UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['rider_id', 'route_name', 'travel_date', 'seats', 'pickup_stop', 'dropoff_stop', 'fare_ils'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['travel_date' => 'date'];
    }

    /**
     * Bookings made today. Older ones are on their way out, even if the server has not deleted them yet.
     *
     * @param  Builder<DemoBooking>  $query
     */
    public function scopeMadeToday(Builder $query): void
    {
        $query->where('created_at', '>=', $this->startOfTodayInGaza());
    }

    /**
     * What the server deletes by itself.
     *
     * @return Builder<DemoBooking>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', $this->startOfTodayInGaza());
    }

    private function startOfTodayInGaza(): Carbon
    {
        return GazaTime::now()->startOfDay()->utc();
    }
}
