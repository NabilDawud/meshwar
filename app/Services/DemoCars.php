<?php

namespace App\Services;

use App\Models\DemoMode;
use App\Models\Vehicle;
use Illuminate\Support\Collection;

/**
 * Five made-up cars, so that people can try the app while no real car is available. They have no driver, no phone
 * number, no position and no times. They always travel in a list of their own, so nobody can take one for a real car.
 */
class DemoCars
{
    public const string LABEL = 'تجريبي';

    /**
     * Each car with the ids of its stops, in order, and the fare from its first stop.
     *
     * @var array<int, array{type: string, seats: int, fares: array<string, int>}>
     */
    private const array CARS = [
        1 => ['type' => 'ajala', 'seats' => 10, 'fares' => [
            'khan_younis_mawasi' => 0, 'deir_al_balah_beach' => 4, 'gaza_al_nabulsi' => 9, 'gaza_seaport' => 12,
        ]],
        2 => ['type' => 'bus', 'seats' => 14, 'fares' => [
            'gaza_seaport' => 0, 'gaza_al_nabulsi' => 3, 'deir_al_balah_beach' => 8, 'khan_younis_mawasi' => 12,
        ]],
        3 => ['type' => 'car', 'seats' => 4, 'fares' => [
            'khan_younis_center_jalal' => 0, 'khan_younis_al_matahen' => 2, 'deir_al_balah_qarara' => 3, 'deir_al_balah_al_baraka' => 5,
        ]],
        4 => ['type' => 'ajala', 'seats' => 8, 'fares' => [
            'deir_al_balah_al_nakheel' => 0, 'al_zawaida_junction' => 2, 'al_bureij_entrance' => 4, 'al_nuseirat_entrance' => 5,
        ]],
        5 => ['type' => 'car', 'seats' => 4, 'fares' => [
            'gaza_palestine_square' => 0, 'gaza_al_saraya' => 1, 'gaza_al_jundi' => 2, 'gaza_al_shifa' => 3, 'gaza_seaport' => 4,
        ]],
    ];

    public function __construct(private readonly GazetteerService $gazetteer) {}

    public function isOn(): bool
    {
        return (bool) DemoMode::query()->value('is_on');
    }

    /**
     * When the admin last turned the demo on or off, or null when that never happened.
     */
    public function changedAt(): ?string
    {
        return DemoMode::query()->first()?->updated_at?->toDateTimeString();
    }

    /**
     * Every demo car as it can run now: only on open stops, and never past one near the danger area.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        $open = $this->gazetteer->stops()->reject(fn (array $stop): bool => isset($stop['status']))->keyBy('id');

        return collect(self::CARS)
            ->map(fn (array $car): array => [
                ...$car,
                'stops' => collect($car['fares'])
                    ->filter(fn (int $fare, string $id): bool => $open->has($id))
                    ->map(fn (int $fare, string $id): array => [
                        'id' => $id,
                        'name' => $open[$id]['name_ar'],
                        'lat' => $open[$id]['lat'],
                        'lng' => $open[$id]['lng'],
                        'fare_ils' => $fare,
                    ])
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $car): bool => count($car['stops']) >= 2)
            ->map(fn (array $car, int $id): array => [
                'id' => $id,
                'label' => self::LABEL,
                'vehicle_type' => $car['type'],
                'vehicle_type_arabic' => (new Vehicle(['type' => $car['type']]))->type_arabic,
                'seat_count' => $car['seats'],
                'route_name' => "من {$car['stops'][0]['name']} إلى ".end($car['stops'])['name'],
                'stops' => $car['stops'],
            ])
            ->values();
    }

    /**
     * The demo cars people may see now, or those that go from one stop to another. None while the demo is off.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forRiders(string $from = '', string $to = ''): Collection
    {
        return $this->isOn()
            ? $this->all()->filter(fn (array $car): bool => $this->part($car, $from, $to) !== [])->values()
            : collect();
    }

    /**
     * The answer of the trip planner when no real trip fits.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function trips(string $from, string $to): Collection
    {
        if ($from === '' || $to === '') {
            return collect();
        }

        return $this->forRiders($from, $to)->map(fn (array $car): array => [
            'id' => $car['id'],
            'label' => $car['label'],
            'vehicle_type_arabic' => $car['vehicle_type_arabic'],
            'from_stop' => $from,
            'to_stop' => $to,
            'fare_ils' => $this->fare($car, $from, $to),
        ]);
    }

    /**
     * @param  array<string, mixed>  $car
     */
    public function fare(array $car, string $from, string $to): int
    {
        $stops = $this->part($car, $from, $to);

        return end($stops)['fare_ils'] - $stops[0]['fare_ils'];
    }

    /**
     * The stops from one name to another, or an empty list when the car doesn't go that way.
     *
     * @param  array<string, mixed>  $car
     * @return list<array<string, mixed>>
     */
    private function part(array $car, string $from, string $to): array
    {
        $names = array_column($car['stops'], 'name');
        $start = $from === '' ? 0 : array_search($from, $names, true);
        $end = $to === '' ? count($names) - 1 : array_search($to, $names, true);

        return $start !== false && $end !== false && $start < $end
            ? array_slice($car['stops'], $start, $end - $start + 1)
            : [];
    }
}
