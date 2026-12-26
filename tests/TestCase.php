<?php

namespace Tests;

use App\Models\StopStatus;
use App\Services\GazetteerService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    /**
     * In tests every stop is open, so closing a stop in the real list never breaks them. It is always the same Saturday,
     * because drivers without a weekly plan are off on Fridays.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-02 09:00');
        $this->markStops([]);
    }

    /**
     * Close stops or mark them as near danger, whatever the real list says today.
     *
     * @param  array<string, string>  $statuses  the status of each stop, by its id
     */
    protected function markStops(array $statuses): void
    {
        $stops = array_map(
            fn (array $stop): array => [
                ...Arr::except($stop, ['status', 'status_checked_on', 'status_changed_at', 'closed_because']),
                ...(isset($statuses[$stop['id']]) ? ['status' => $statuses[$stop['id']], 'status_checked_on' => '2026-12-25'] : []),
            ],
            File::json(base_path('data/gaza-gazetteer.json')),
        );

        $this->app->forgetInstance(GazetteerService::class);
        $this->app->singleton(GazetteerService::class, fn (): GazetteerService => new GazetteerService($stops, StopStatus::all()));
    }
}
