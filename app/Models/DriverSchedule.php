<?php

namespace App\Models;

use App\Services\GazaTime;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverSchedule extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'driver_id',
        'day_of_week',
        'route_id',
        'start_time',
        'end_time',
        'is_day_off',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_day_off' => 'boolean',
        ];
    }

    /**
     * The end is when the last trip leaves. Before the start means after midnight, or a mistake.
     */
    public function endsBeforeItStarts(): bool
    {
        return $this->start_time !== null
            && $this->end_time !== null
            && self::clock($this->end_time) < self::clock($this->start_time);
    }

    /**
     * Whether the last trip of today has left. Nobody knows that when the driver never said when it leaves.
     */
    public function lastTripHasLeft(): bool
    {
        return $this->end_time !== null
            && ! $this->endsBeforeItStarts()
            && GazaTime::now()->format('H:i') > self::clock($this->end_time);
    }

    /**
     * Some hours were saved as 7:00 instead of 07:00, which sorts wrongly and leaves a time field empty.
     */
    public static function clock(?string $time): ?string
    {
        return $time === null ? null : str_pad($time, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Driver who owns this schedule entry.
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * Assigned route for this day of week.
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(DriverRoute::class, 'route_id');
    }

    /**
     * Human-friendly Arabic name for the day of the week.
     */
    public function getDayNameArabicAttribute(): string
    {
        return match ($this->day_of_week) {
            0 => 'الأحد',
            1 => 'الإثنين',
            2 => 'الثلاثاء',
            3 => 'الأربعاء',
            4 => 'الخميس',
            5 => 'الجمعة',
            6 => 'السبت',
            default => 'غير محدد',
        };
    }
}
