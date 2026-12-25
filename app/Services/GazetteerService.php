<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class GazetteerService
{
    /**
     * Every stop the app knows, with its real place from OpenStreetMap.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function stops(): Collection
    {
        return once(fn (): Collection => collect(File::json(base_path('data/gaza-gazetteer.json'))));
    }

    /**
     * Find a stop by its id. Older routes were saved without ids, so those are found by their exact name.
     *
     * @return array<string, mixed>|null
     */
    public function find(?string $id, ?string $name): ?array
    {
        return $id === null
            ? $this->stops()->firstWhere('name_ar', $name)
            : $this->stops()->firstWhere('id', $id);
    }
}
