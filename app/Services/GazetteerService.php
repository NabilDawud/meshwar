<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * The stops the app knows, from data/gaza-gazetteer.json.
 *
 * A stop with the status "closed" lies inside the Yellow Line, a military danger area on OpenStreetMap
 * (way 1313327399). A stop with the status "warning" lies less than one kilometre from it. To close a stop,
 * change its status in that file and write the day of the check next to it.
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
     * @param  list<array<string, mixed>>  $stops
     */
    public function __construct(private readonly array $stops)
    {
        foreach ($stops as $stop) {
            $this->known[$stop['id']] = $stop;
            $this->known[$stop['name_ar']] = $stop;
        }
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
     * A route's stops as people may use them now: closed ones are left out, and those near danger are marked.
     *
     * @param  array<int, mixed>  $stops
     * @return list<mixed>
     */
    public function usable(array $stops): array
    {
        $usable = [];

        foreach ($stops as $stop) {
            $status = $this->find($stop['id'] ?? null, null)['status']
                ?? $this->find(null, $stop['name'] ?? null)['status']
                ?? null;

            if ($status !== 'closed') {
                $usable[] = $status === null ? $stop : [...$stop, 'status' => $status];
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
                return "أوقفنا محطة «{$stop['name_ar']}» لأن الخريطة تضعها داخل منطقة عسكرية خطرة.";
            }
        }

        return null;
    }

    /**
     * The newest check in the list, or null when no stop is marked. Phones drop what they saved before that day.
     */
    public function lastCheckedOn(): ?string
    {
        return collect($this->stops)->max('status_checked_on');
    }

    /**
     * The day the map was last checked for the stops near danger, or null when there are none.
     */
    public function warningsCheckedOn(): ?string
    {
        return $this->stops()->where('status', 'warning')->min('status_checked_on');
    }
}
