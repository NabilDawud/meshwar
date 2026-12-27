<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\GazaTime;
use App\Services\PhoneNumber;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable(['name', 'email', 'phone', 'role', 'google_id', 'avatar', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'is_admin', 'suspended_at'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * What a suspended person reads instead of the app.
     */
    public const string SUSPENDED = 'أوقفنا هذا الحساب على مشوار، ولا يمكن استخدامه الآن.';

    /**
     * Friday, until the driver plans something else.
     */
    public const int USUAL_DAY_OFF = CarbonInterface::FRIDAY;

    /**
     * Get the single vehicle registered by this driver.
     */
    public function vehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class, 'driver_id');
    }

    /**
     * Get the single active or primary route registered by this driver.
     */
    public function driverRoute(): HasOne
    {
        return $this->hasOne(DriverRoute::class, 'driver_id')->where('is_active', true);
    }

    /**
     * Get all saved routes registered by this driver.
     */
    public function driverRoutes(): HasMany
    {
        return $this->hasMany(DriverRoute::class, 'driver_id');
    }

    /**
     * What the driver saved in the weekly plan for a day of the week.
     */
    public function planOn(int $dayOfWeek): ?DriverSchedule
    {
        return $this->schedules->firstWhere('day_of_week', $dayOfWeek);
    }

    /**
     * The route this driver takes on a day of the week: the planned one, or else the main one.
     */
    public function routeOn(int $dayOfWeek): ?DriverRoute
    {
        $planned = $this->planOn($dayOfWeek)?->route_id;

        return $this->driverRoutes->firstWhere('id', $planned)
            ?? $this->driverRoutes->firstWhere('is_active', true)
            ?? $this->driverRoutes->first();
    }

    public function todaysRoute(): ?DriverRoute
    {
        return $this->routeOn(GazaTime::today()->dayOfWeek);
    }

    /**
     * Whether the weekly plan says that this driver works on a day of the week.
     */
    public function worksOn(int $dayOfWeek): bool
    {
        $plan = $this->planOn($dayOfWeek);

        return $plan ? ! $plan->is_day_off : $dayOfWeek !== self::USUAL_DAY_OFF;
    }

    /**
     * End a live trip left on another route, after the plan or the day changed. Only today's route can have one.
     */
    public function endTripsOnOtherRoutes(): void
    {
        $this->load(['driverRoutes', 'schedules']);

        $this->driverRoutes()
            ->whereKeyNot($this->todaysRoute()?->id)
            ->where('is_trip_active', true)
            ->update(DriverRoute::NO_LIVE_TRIP);
    }

    /**
     * Get weekly schedules registered by this driver.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(DriverSchedule::class, 'driver_id');
    }

    /**
     * Get bookings made by this rider.
     */
    public function riderBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'rider_id');
    }

    /**
     * Get trip ratings received by this driver.
     */
    public function ratingsReceived(): HasMany
    {
        return $this->hasMany(TripRating::class, 'driver_id');
    }

    /**
     * Get trip ratings given by this rider.
     */
    public function ratingsGiven(): HasMany
    {
        return $this->hasMany(TripRating::class, 'rider_id');
    }

    /**
     * Reads the average and the number of ratings together with the drivers, so that a list doesn't ask for each driver again.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithRatingSummary(Builder $query): void
    {
        $query->withAvg('ratingsReceived', 'rating')->withCount('ratingsReceived');
    }

    /**
     * Dynamic average 1-5 rating for driver based on completed trip ratings.
     */
    public function getAverageRatingAttribute(): float
    {
        $avg = array_key_exists('ratings_received_avg_rating', $this->attributes)
            ? $this->attributes['ratings_received_avg_rating']
            : $this->ratingsReceived()->avg('rating');

        return $avg !== null ? round((float) $avg, 1) : 0.0;
    }

    /**
     * Total number of reviews received by this driver.
     */
    public function getRatingsCountAttribute(): int
    {
        return (int) ($this->attributes['ratings_received_count'] ?? $this->ratingsReceived()->count());
    }

    /**
     * People write their number in many ways. It is saved in one.
     */
    public function setPhoneAttribute(?string $phone): void
    {
        $this->attributes['phone'] = PhoneNumber::saved($phone);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'suspended_at' => 'datetime',
        ];
    }
}
