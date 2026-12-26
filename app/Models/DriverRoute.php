<?php

namespace App\Models;

use App\Services\GazetteerService;
use App\Services\SegmentFares;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;

class DriverRoute extends Model
{
    use HasFactory;

    /** A deleted route with bookings stays in the database, for the trip history of its riders and its driver. */
    use SoftDeletes;

    public const int MAX_PER_DRIVER = 10;

    /**
     * After this long without a word from the driver's phone, the trip counts as over.
     */
    public const int SILENT_TRIP_HOURS = 2;

    /**
     * How a route looks with no live trip. The last position may be the driver's home, so it is never kept.
     *
     * @var array<string, mixed>
     */
    public const array NO_LIVE_TRIP = [
        'is_trip_active' => false,
        'last_latitude' => null,
        'last_longitude' => null,
        'last_landmark' => null,
        'last_position_at' => null,
        'left_route_at' => null,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'driver_id',
        'name',
        'start_point',
        'first_trip_time',
        'status',
        'is_active',
        'is_two_way',
        'active_direction',
        'is_trip_active',
        'last_latitude',
        'last_longitude',
        'last_landmark',
        'last_position_at',
        'left_route_at',
        'stops',
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'is_two_way' => true,
        'active_direction' => 'outbound',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stops' => 'array',
            'is_active' => 'boolean',
            'is_two_way' => 'boolean',
            'is_trip_active' => 'boolean',
            'last_latitude' => 'float',
            'last_longitude' => 'float',
            'last_position_at' => 'datetime',
            'left_route_at' => 'datetime',
        ];
    }

    /**
     * Drivers type "<->" for a route that goes both ways, and riders see a sign they know.
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (?string $name): ?string => $name === null ? null : str_replace('<->', '⇄', $name));
    }

    /**
     * The stops people can use now, with their fares added up. A closed stop stays saved, so it comes back when it opens again.
     *
     * @return Attribute<list<mixed>, never>
     */
    protected function stops(): Attribute
    {
        return Attribute::get(fn (?string $saved): array => SegmentFares::closeGaps(
            app(GazetteerService::class)->usable(SegmentFares::addUp($this->fromJson($saved) ?? [])),
        ));
    }

    /**
     * The open stops for the planner, each with the dangerous closed stops that the way to it passes.
     *
     * @return list<array<string, mixed>>
     */
    public function stopsWithDanger(): array
    {
        $closed = app(GazetteerService::class)->closedOnTheWay($this->fromJson($this->attributes['stops'] ?? null) ?? []);

        return array_map(
            fn (array $stop, array $names): array => $names === [] ? $stop : [...$stop, 'closed_on_the_way' => $names],
            $this->stops,
            $closed,
        );
    }

    /**
     * Where the route starts now: the first open stop when the saved start is closed.
     *
     * @return Attribute<string|null, never>
     */
    protected function startPoint(): Attribute
    {
        return Attribute::get(fn (?string $saved): ?string => app(GazetteerService::class)->closedReason($saved) === null
            ? $saved
            : ($this->stops[0]['name'] ?? $saved));
    }

    /**
     * Saved stops that nobody can use now because they are closed.
     *
     * @return list<string>
     */
    public function closedStopNames(): array
    {
        $saved = $this->fromJson($this->attributes['stops'] ?? null) ?? [];

        return array_values(array_diff(array_column($saved, 'name'), array_column($this->stops, 'name')));
    }

    /**
     * Whether this stop was saved on the route, open or closed. Older routes were saved without stop ids.
     *
     * @param  array<string, mixed>  $stop
     */
    public function includesStop(array $stop): bool
    {
        return collect($this->fromJson($this->attributes['stops'] ?? null) ?? [])->contains(
            fn (array $saved): bool => ($saved['id'] ?? null) === $stop['id'] || ($saved['name'] ?? null) === $stop['name_ar'],
        );
    }

    /**
     * Routes riders can use now: the driver is on the road, and the driver's account is not suspended.
     *
     * @param  Builder<DriverRoute>  $query
     */
    public function scopeOpenToRiders(Builder $query): void
    {
        $query->whereIn('status', ['on_route', 'temporary_route'])
            ->whereHas('driver', fn (Builder $driver) => $driver->whereNull('suspended_at'));
    }

    /**
     * When the first and the last trip leave on a day of the week. Without an end, the driver never said when the last one does.
     *
     * @return array{start_time: string, end_time: ?string}
     */
    public function hoursOn(int $dayOfWeek): array
    {
        $plan = $this->driver->planOn($dayOfWeek);

        return [
            'start_time' => DriverSchedule::clock($plan?->start_time ?? $this->first_trip_time),
            'end_time' => DriverSchedule::clock($plan?->end_time),
        ];
    }

    /**
     * Whether a time is between the first and the last trip of a day. Nobody knows that the last trip has left when the
     * driver never said when it does.
     */
    public function runsAt(int $dayOfWeek, string $time): bool
    {
        ['start_time' => $start, 'end_time' => $end] = $this->hoursOn($dayOfWeek);
        $time = DriverSchedule::clock($time);

        return match (true) {
            $end === null => $time >= $start,
            $start <= $end => $time >= $start && $time <= $end,
            // Through the night, such as from 22:00 to 04:00
            default => $time >= $start || $time <= $end,
        };
    }

    /**
     * Whether riders can travel on this route. A trip needs at least two open stops.
     */
    public function hasTrip(): bool
    {
        return count($this->stops) >= 2;
    }

    /**
     * Get the driver user who operates this route.
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * Get bookings on this route.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'route_id');
    }

    /**
     * Get weekly schedule assignments using this route.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(DriverSchedule::class, 'route_id');
    }

    /**
     * Routes with a vehicle on a live trip, by the same rule as hasLivePosition().
     *
     * @param  Builder<DriverRoute>  $query
     */
    public function scopeOnTheRoad(Builder $query): void
    {
        $query->where('is_trip_active', true)
            ->whereNotNull('last_latitude')
            ->where('last_position_at', '>', now()->subHours(self::SILENT_TRIP_HOURS));
    }

    /**
     * Whether the vehicle is on a live trip, so that its position may be shown to riders.
     */
    public function hasLivePosition(): bool
    {
        return $this->is_trip_active
            && $this->last_latitude !== null
            && $this->last_position_at !== null
            && $this->last_position_at->isAfter(now()->subHours(self::SILENT_TRIP_HOURS));
    }

    /**
     * Calculate age of last recorded position in minutes.
     */
    public function getPositionAgeMinutesAttribute(): ?int
    {
        if (! $this->last_position_at) {
            return null;
        }

        return max(0, (int) $this->last_position_at->diffInMinutes(now()));
    }

    /**
     * Format position age into clear, natural Arabic text (strictly NO speculative ETAs).
     */
    public function getPositionAgeArabicAttribute(): string
    {
        $minutes = $this->position_age_minutes;

        if ($minutes === null) {
            return 'غير متوفر';
        }

        if ($minutes === 0) {
            return 'الآن (أقل من دقيقة)';
        }

        if ($minutes === 1) {
            return 'منذ دقيقة واحدة';
        }

        if ($minutes === 2) {
            return 'منذ دقيقتين';
        }

        if ($minutes <= 10) {
            return "منذ {$minutes} دقائق";
        }

        if ($minutes < 60) {
            return "منذ {$minutes} دقيقة";
        }

        // Carbon leaves a space after the Arabic "and", which belongs to the next word
        return str_replace(' و ', ' و', $this->last_position_at->locale('ar')->diffForHumans(['parts' => 2, 'join' => true]));
    }

    /**
     * Get Arabic label for operational status.
     */
    public function getStatusArabicAttribute(): string
    {
        return match ($this->status) {
            'on_route' => 'عامل على الخط المعتاد',
            'temporary_route' => 'مسار مؤقت',
            'off_route' => 'خارج الخط حالياً',
            'skip_work' => 'إجازة / متوقف اليوم',
            default => 'غير محدد',
        };
    }

    /**
     * Determine if this route is a two-way round-trip corridor.
     */
    public function isTwoWay(): bool
    {
        return (bool) ($this->is_two_way ?? true);
    }

    /**
     * Determine if the active trip is currently in the outbound direction.
     */
    public function isOutbound(): bool
    {
        return ($this->active_direction ?? 'outbound') === 'outbound';
    }

    /**
     * Determine if the active trip is currently in the return direction.
     */
    public function isReturn(): bool
    {
        return ($this->active_direction ?? 'outbound') === 'return';
    }

    /**
     * Find a stop's index and payload by landmark name or partial match.
     *
     * @return array{index: int, stop: array<string, mixed>}|null
     */
    public function findStopMatch(?string $name): ?array
    {
        if (! $name || empty($this->stops) || ! is_array($this->stops)) {
            return null;
        }

        $trimmed = trim($name);

        foreach ($this->stops as $index => $stop) {
            $stopName = trim($stop['name'] ?? '');
            if ($stopName === $trimmed) {
                return ['index' => $index, 'stop' => $stop];
            }
        }

        foreach ($this->stops as $index => $stop) {
            $stopName = trim($stop['name'] ?? '');
            if ($stopName !== '' && (str_contains($stopName, $trimmed) || str_contains($trimmed, $stopName))) {
                return ['index' => $index, 'stop' => $stop];
            }
        }

        return null;
    }

    /**
     * Whether this route goes from one place to another, as people typed them. A name of one or two letters is part of
     * almost every stop, so it says nothing.
     */
    public function passes(string $from, string $to): bool
    {
        if (min(mb_strlen(trim($from)), mb_strlen(trim($to))) < 3) {
            return false;
        }

        $start = $this->findStopMatch($from);
        $end = $this->findStopMatch($to);

        return $start !== null && $end !== null && $this->whyNoTripBetween($start['stop']['name'], $end['stop']['name']) === null;
    }

    /**
     * Why nobody can ride this route from one stop to another, or null when they can.
     */
    public function whyNoTripBetween(string $pickup, string $dropoff): ?string
    {
        $names = array_column($this->stops, 'name');
        $strange = array_values(array_diff([$pickup, $dropoff], $names))[0] ?? null;

        return match (true) {
            $strange !== null => "محطة «{$strange}» ليست على هذا الخط. اختر محطة من محطات الخط.",
            $pickup === $dropoff => 'اخترت المحطة نفسها للركوب والنزول. اختر محطتين مختلفتين.',
            ! $this->isTwoWay() && array_search($pickup, $names, true) > array_search($dropoff, $names, true) => "هذا الخط باتجاه واحد، ولا يعود من «{$pickup}» إلى «{$dropoff}».",
            default => null,
        };
    }

    /**
     * What a trip costs, the same in both directions. Without a name it starts at the first stop or ends at the last.
     * 0 means that nobody knows: the driver typed no fare, or a stop is not on this route.
     */
    public function calculateSegmentFare(?string $pickup, ?string $dropoff, int $seats = 1): float
    {
        $stops = $this->stops;
        $from = blank($pickup) ? ($stops[0] ?? null) : ($this->findStopMatch($pickup)['stop'] ?? null);
        $to = blank($dropoff) ? Arr::last($stops) : ($this->findStopMatch($dropoff)['stop'] ?? null);

        // From the last stop, or to the first one, people ride the whole way back
        if ($from === $to && (blank($pickup) || blank($dropoff))) {
            [$from, $to] = [$stops[0] ?? null, Arr::last($stops)];
        }

        return $from && $to ? round(SegmentFares::between($from, $to) * $seats, 2) : 0.0;
    }

    /**
     * Get human-friendly Arabic label for the active trip heading.
     */
    public function getActiveDirectionArabicAttribute(): string
    {
        return match ($this->active_direction ?? 'outbound') {
            'return' => 'رحلة العودة',
            default => 'رحلة الذهاب',
        };
    }
}
