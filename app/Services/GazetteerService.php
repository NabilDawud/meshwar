<?php

namespace App\Services;

use App\Models\StopStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The stops the app knows, from data/gaza-gazetteer.json, with the changes the admin made on top.
 *
 * A stop with the status "closed" lies inside the Yellow Line, a military danger area on OpenStreetMap
 * (way 1313327399). With "closed_because": "near_danger" it lies less than one kilometre outside, and Nabil closed it;
 * north_al_falouja stayed closed when its real place turned out to be a little further away. A stop with the status
 * "warning" lies less than one kilometre from it, or Nabil marked it by hand: gaza_asqula and gaza_al_sidra, a little
 * further away. Stops are closed and opened on the admin page. The file only changes after a new check of the map, with
 * the day of that check, and "status_changed_at" when phones have to drop a list from that same day. In a large town
 * "area" splits the lists on the pages, and "also" is another name people know the stop by.
 */
class GazetteerService
{
    /**
     * A straight line that passes a closed stop at less than this may lead through danger. Roads bend, so it is more than
     * the one kilometre of the warnings: with one kilometre, trips on Salah al-Din Road past Netzarim had no warning.
     */
    private const int PASSING_METERS = 1500;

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
     * Stops outside the danger area but close to it, by their id.
     *
     * @var array<string, true>
     */
    private array $nearDanger = [];

    /**
     * @param  list<array<string, mixed>>  $stops
     * @param  iterable<StopStatus>  $changes  what the admin changed
     */
    public function __construct(array $stops, iterable $changes = [])
    {
        $changes = collect($changes)->keyBy('stop_id');

        foreach ($stops as $stop) {
            if (($stop['status'] ?? null) === 'closed' && ! isset($stop['closed_because'])) {
                $this->insideDanger[$stop['id']] = true;
            } elseif (isset($stop['status'])) {
                $this->nearDanger[$stop['id']] = true;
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
            $now = $this->asListed($stop);

            if (($now['status'] ?? null) !== 'closed') {
                $usable[] = [...$stop, ...Arr::only($now, ['lat', 'lng', 'status'])];
            }
        }

        return $usable;
    }

    /**
     * For each open stop of a saved route, the stops closed because of danger that the way there from the open stop before
     * it passes: those saved between the two, and those near the straight line. Nobody knows the road a driver takes.
     *
     * @param  array<int, mixed>  $stops
     * @return list<list<string>>
     */
    public function closedOnTheWay(array $stops): array
    {
        $dangerous = $this->all()->where('status', 'closed')->filter(
            fn (array $stop): bool => isset($this->insideDanger[$stop['id']]) || isset($this->nearDanger[$stop['id']]),
        )->keyBy('name_ar');
        $ways = [];
        $skipped = [];
        $before = null;

        foreach ($stops as $stop) {
            $now = $this->asListed($stop);

            if (($now['status'] ?? null) === 'closed') {
                $skipped[] = $now['name_ar'];

                continue;
            }

            $here = [...$stop, ...$now];
            $ways[] = $before === null ? [] : $dangerous
                ->filter(fn (array $closed, string $name): bool => in_array($name, $skipped, true) || $this->isPassed($closed, $before, $here))
                ->keys()
                ->all();
            $before = $here;
            $skipped = [];
        }

        return $ways;
    }

    /**
     * Why people cannot use these stops, or null when all of them are open.
     */
    public function closedReason(?string ...$names): ?string
    {
        foreach ($names as $name) {
            $stop = $this->find(null, $name);

            if (($stop['status'] ?? null) === 'closed') {
                return match (true) {
                    $this->isInsideDanger($stop['id']) => "أوقفنا محطة «{$stop['name_ar']}» لأن الخريطة تضعها داخل منطقة عسكرية خطرة.",
                    isset($this->nearDanger[$stop['id']]) => "أوقفنا محطة «{$stop['name_ar']}» لأنها قريبة من منطقة عسكرية خطرة.",
                    default => "محطة «{$stop['name_ar']}» مغلقة الآن. آخر فحص: {$stop['status_checked_on']}.",
                };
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
     * What the list says now about a saved stop, or nothing when it is not on the list.
     *
     * @param  array<string, mixed>  $stop
     * @return array<string, mixed>
     */
    private function asListed(array $stop): array
    {
        return [...($this->find(null, $stop['name'] ?? null) ?? []), ...($this->find($stop['id'] ?? null, null) ?? [])];
    }

    /**
     * Whether the straight way between two stops leads past a closed one. When the nearest point is one of the two stops
     * themselves, the way leads away from it, and that stop has its own warning.
     *
     * @param  array<string, mixed>  $closed
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    private function isPassed(array $closed, array $from, array $to): bool
    {
        if (! isset($from['lat'], $from['lng'], $to['lat'], $to['lng'])) {
            return false;
        }

        // Metres east and north of the first stop. Gaza is small enough to count as flat.
        $metersFrom = fn (array $stop): array => [
            ($stop['lng'] - $from['lng']) * 111_320 * cos(deg2rad($from['lat'])),
            ($stop['lat'] - $from['lat']) * 111_320,
        ];
        [$east, $north] = $metersFrom($to);
        [$closedEast, $closedNorth] = $metersFrom($closed);
        $length = hypot($east, $north);

        if ($length <= 0) {
            return false;
        }

        $along = ($closedEast * $east + $closedNorth * $north) / $length;
        $aside = abs($closedEast * $north - $closedNorth * $east) / $length;

        return $along > 0 && $along < $length && $aside < self::PASSING_METERS;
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
