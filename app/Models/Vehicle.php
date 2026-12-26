<?php

namespace App\Models;

use App\Services\GazaTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Vehicle extends Model
{
    use HasFactory;

    /**
     * Pictures that come with the app, for a vehicle without its own photo yet.
     *
     * @var list<string>
     */
    public const array SAMPLE_PHOTOS = ['/images/sample-ajala.svg', '/images/sample-car.svg'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'driver_id',
        'type',
        'seat_count',
        'license_plate',
        'status',
        'photos',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_count' => 'integer',
            'photos' => 'array',
        ];
    }

    /**
     * Cars riders can see: in use, and with a driver whose account is not suspended.
     *
     * @param  Builder<Vehicle>  $query
     */
    public function scopeOpenToRiders(Builder $query): void
    {
        $query->where('status', 'active')
            ->whereHas('driver', fn (Builder $driver) => $driver->whereNull('suspended_at'));
    }

    /**
     * The cars riders can travel with on a day, each with the route it takes then as `resolved_route`. The list of
     * vehicles and the trip planner both start from here, so they always offer the same cars.
     *
     * @return EloquentCollection<int, Vehicle>
     */
    public static function runningOn(CarbonInterface $day): EloquentCollection
    {
        return static::query()
            ->openToRiders()
            ->with(['driver.driverRoutes', 'driver.schedules'])
            ->orderBy('id')
            ->get()
            ->filter(function (Vehicle $vehicle) use ($day): bool {
                $vehicle->resolved_route = $vehicle->driver->routeOn($day->dayOfWeek);

                return $vehicle->resolved_route !== null && $vehicle->whyNotRunning($vehicle->resolved_route, $day) === null;
            });
    }

    /**
     * Why riders can't travel with this vehicle on a route on a day, or null when they can. The list of vehicles and the
     * booking follow the same rule.
     */
    public function whyNotRunning(DriverRoute $route, CarbonInterface $day): ?string
    {
        $isToday = GazaTime::isToday($day);
        $plan = $this->driver->planOn($day->dayOfWeek);
        $isOnTheRoad = $isToday && $route->hasLivePosition();

        return match (true) {
            $this->driver->suspended_at !== null => 'هذا السائق لم يعد متاحاً على مشوار. اختر سيارة أخرى.',
            $this->status !== 'active' => 'هذه المركبة في الصيانة الآن. اختر مركبة أخرى.',
            $isToday && $route->status === 'off_route' => 'السائق خارج الخط اليوم. اختر مركبة أخرى أو يوماً آخر.',
            $isToday && $route->status === 'skip_work' => 'السائق لا يعمل اليوم. اختر مركبة أخرى أو يوماً آخر.',
            // Starting a trip on a day off means that the driver works after all
            ! $this->driver->worksOn($day->dayOfWeek) && ! $isOnTheRoad => 'هذا اليوم إجازة السائق الأسبوعية. اختر مركبة أخرى أو يوماً آخر.',
            $isToday && ! $isOnTheRoad && $plan?->lastTripHasLeft() => "انطلقت آخر رحلة لهذا السائق اليوم (الساعة {$plan->end_time}). اختر يوماً آخر أو مركبة أخرى.",
            ! $route->hasTrip() => 'محطات هذا الخط مغلقة الآن. اختر مركبة أخرى.',
            default => null,
        };
    }

    /**
     * Seats that are neither booked on a day nor taken by a street passenger. All routes of the driver share them, so no
     * seat is sold twice.
     *
     * @param  Collection<int, int>  $takenByRoute
     * @param  Collection<int, int>  $streetByDriver  from StreetPassenger::seatsByDriver()
     */
    public function freeSeats(Collection $takenByRoute, Collection $streetByDriver): int
    {
        $booked = $this->driver->driverRoutes->sum(fn (DriverRoute $route): int => (int) $takenByRoute->get($route->id, 0));

        return max(0, $this->seat_count - $booked - (int) $streetByDriver->get($this->driver_id, 0));
    }

    /**
     * Get the driver user who owns this single vehicle.
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * The driver's own pictures. `photos` holds the address of each, in the order the driver chose.
     */
    public function photoFiles(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class);
    }

    /**
     * Get Arabic label for vehicle type.
     */
    public function getTypeArabicAttribute(): string
    {
        return match ($this->type) {
            'ajala' => 'عجلة',
            'bus' => 'باص / ميكروباص',
            'car' => 'سيارة',
            default => 'مركبة',
        };
    }
}
