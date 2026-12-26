<?php

namespace App\Services;

use App\Models\StopStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The stops the app knows, from data/gaza-gazetteer.json, with the changes the admin made on top.
 *
 * A stop with the status "closed" lies inside the Yellow Line, a military danger area on OpenStreetMap
 * (way 1313327399). A stop with the status "warning" lies less than one kilometre from it, or Nabil marked it by hand:
 * gaza_asqula and gaza_al_sidra, a little further away. Stops are closed and opened on the admin page. The file only
 * changes after a new check of the map, with the day of that check. In a large town "area" splits the lists on the pages,
 * and "also" is another name people know the stop by.
 */
class GazetteerService
{
    /**
     * Every stop by its id and by its name, because older routes were saved without ids.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $known = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $stops = [];

    /**
     * Stops that the map itself puts inside the danger area, by their id.
     *
     * @var array<string, true>
     */
    private array $insideDanger = [];

    /**
     * @param  list<array<string, mixed>>  $stops
     * @param  iterable<StopStatus>  $changes  what the admin changed
     */
    public function __construct(array $stops, iterable $changes = [])
    {
        $changes = collect($changes)->keyBy('stop_id');

        foreach ($stops as $stop) {
            if (($stop['status'] ?? null) === 'closed') {
                $this->insideDanger[$stop['id']] = true;
            }

            $stop = $this->withChange($stop, $changes->get($stop['id']));

            $this->stops[] = $stop;
            $this->known[$stop['id']] = $stop;
            $this->known[$stop['name_ar']] = $stop;
        }
    }

    /**
     * Every stop, closed ones too.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return collect($this->stops);
    }

    /**
     * The stops people can choose from.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function stops(): Collection
    {
        return collect($this->stops)->where('status', '!==', 'closed')->values();
    }

    /**
     * Find a stop, open or closed, by its id. Older routes were saved without ids, so those are found by their exact name.
     *
     * @return array<string, mixed>|null
     */
    public function find(?string $id, ?string $name): ?array
    {
        return $this->known[$id ?? $name ?? ''] ?? null;
    }

    /**
     * A route's stops as people may use them now: closed ones are left out, those near danger are marked, and each one is
     * where the list has it now, so that a corrected place reaches routes saved earlier.
     *
     * @param  array<int, mixed>  $stops
     * @return list<mixed>
     */
    public function usable(array $stops): array
    {
        $usable = [];

        foreach ($stops as $stop) {
            $byId = $this->find($stop['id'] ?? null, null);
            $byName = $this->find(null, $stop['name'] ?? null);
            $status = $byId['status'] ?? $byName['status'] ?? null;

            if ($status !== 'closed') {
                $usable[] = [
                    ...$stop,
                    ...Arr::only($byId ?? $byName ?? [], ['lat', 'lng']),
                    ...($status === null ? [] : ['status' => $status]),
                ];
            }
        }

        return $usable;
    }

    /**
     * Why people cannot use these stops, or null when all of them are open.
     */
    public function closedReason(?string ...$names): ?string
    {
        foreach ($names as $name) {
            $stop = $this->find(null, $name);

            if (($stop['status'] ?? null) === 'closed') {
                return $this->isInsideDanger($stop['id'])
                    ? "أوقفنا محطة «{$stop['name_ar']}» لأن الخريطة تضعها داخل منطقة عسكرية خطرة."
                    : "محطة «{$stop['name_ar']}» مغلقة الآن. آخر فحص: {$stop['status_checked_on']}.";
            }
        }

        return null;
    }

    /**
     * Whether the map puts this stop inside the military danger area, even if the admin opened it.
     */
    public function isInsideDanger(string $id): bool
    {
        return isset($this->insideDanger[$id]);
    }

    /**
     * When the list last changed, or null when no stop is marked. Phones drop what they saved before that. A change
     * by the admin counts to the second, so that a second change on the same day reaches phones too.
     */
    public function lastCheckedOn(): ?string
    {
        return $this->all()->max(fn (array $stop): ?string => $stop['status_changed_at'] ?? $stop['status_checked_on'] ?? null);
    }

    /**
     * The day the map was last checked for the stops near danger, or null when there are none.
     */
    public function warningsCheckedOn(): ?string
    {
        return $this->stops()->where('status', 'warning')->min('status_checked_on');
    }

    /**
     * Put the admin's change on a stop, unless the map was checked after it.
     *
     * @param  array<string, mixed>  $stop
     * @return array<string, mixed>
     */
    private function withChange(array $stop, ?StopStatus $change): array
    {
        if ($change === null || $change->checked_on->toDateString() < ($stop['status_checked_on'] ?? '')) {
            return $stop;
        }

        return [
            ...Arr::except($stop, 'status'),
            ...($change->status === 'open' ? [] : ['status' => $change->status]),
            'status_checked_on' => $change->checked_on->toDateString(),
            'status_changed_at' => $change->updated_at->toDateTimeString(),
        ];
    }
}
