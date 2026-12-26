<?php

namespace App\Models;

use App\Services\GazaTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class SpecialRequest extends Model
{
    use HasFactory;

    /**
     * How many requests one rider can have open at the same time.
     */
    public const int MAX_OPEN_PER_RIDER = 5;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'rider_id',
        'origin_name',
        'destination_name',
        'departure_date',
        'departure_window',
        'seats_needed',
        'notes',
        'status',
        'accepted_offer_id',
        'client_mutation_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'departure_date' => 'date:Y-m-d',
        'seats_needed' => 'integer',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(SpecialOffer::class, 'request_id');
    }

    public function acceptedOffer(): BelongsTo
    {
        return $this->belongsTo(SpecialOffer::class, 'accepted_offer_id');
    }

    public function rating(): HasOne
    {
        return $this->hasOne(TripRating::class, 'special_request_id');
    }

    /**
     * Requests that drivers can still answer. One whose day has passed is over, even if nobody closed it.
     *
     * @param  Builder<SpecialRequest>  $query
     */
    public function scopeAwaitingOffers(Builder $query): void
    {
        $query->where('status', 'open')->whereDate('departure_date', '>=', GazaTime::today());
    }

    /**
     * Trips a driver agreed on with the rider and still has to make.
     *
     * @param  Builder<SpecialRequest>  $query
     */
    public function scopeAcceptedFrom(Builder $query, User $driver): void
    {
        $query->where('status', 'accepted')->whereHas('acceptedOffer', fn (Builder $offer) => $offer->where('driver_id', $driver->id));
    }

    public function isAwaitingOffers(): bool
    {
        return $this->status === 'open' && ! $this->departure_date->isBefore(GazaTime::today());
    }

    /**
     * Drivers who can take this trip: one of their routes passes both places, and their vehicle works and has enough seats.
     *
     * @return Collection<int, User>
     */
    public function driversOnTheWay(): Collection
    {
        return Vehicle::query()
            ->openToRiders()
            ->where('seat_count', '>=', $this->seats_needed)
            ->with('driver.driverRoutes')
            ->get()
            ->map(fn (Vehicle $vehicle): User => $vehicle->driver)
            ->filter(fn (User $driver): bool => $driver->driverRoutes->contains(
                fn (DriverRoute $route): bool => $route->passes($this->origin_name, $this->destination_name),
            ));
    }

    /**
     * Why a driver can't offer this vehicle for the trip, or null when they can.
     */
    public function whyNotWith(?Vehicle $vehicle): ?string
    {
        return match (true) {
            $vehicle === null => 'أضف مركبتك أولاً، ثم قدّم عرضك.',
            $vehicle->status !== 'active' => 'مركبتك في الصيانة. غيّر حالتها أولاً، ثم قدّم عرضك.',
            $vehicle->seat_count < $this->seats_needed => "مقاعد مركبتك لا تكفي. المطلوب: {$this->seats_needed}، وفي مركبتك: {$vehicle->seat_count}.",
            default => null,
        };
    }

    /**
     * Why the rider can't cancel this request any more, or null when they can.
     */
    public function whyNotCancellable(): ?string
    {
        return match (true) {
            $this->status === 'completed' => 'انتهى هذا المشوار، فلا يمكن إلغاؤه.',
            $this->status === 'cancelled' => 'هذا الطلب ملغي من قبل.',
            $this->departure_date->isBefore(GazaTime::today()) => 'مضى يوم هذا المشوار، فلا يمكن إلغاؤه.',
            default => null,
        };
    }

    public function getStatusArabicAttribute(): string
    {
        return match ($this->status) {
            'open' => 'مفتوح لتلقي العروض',
            'accepted' => 'تم قبول عرض وتأكيد المشوار',
            'completed' => 'مكتمل (تم الوصول)',
            'cancelled' => 'ملغي',
            default => 'غير محدد',
        };
    }
}
