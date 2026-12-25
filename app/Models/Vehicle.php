<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
