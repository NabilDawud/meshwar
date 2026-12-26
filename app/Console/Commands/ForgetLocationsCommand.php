<?php

namespace App\Console\Commands;

use App\Models\DriverRoute;
use App\Models\LocationShare;
use App\Models\StreetPassenger;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class ForgetLocationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'meshwar:forget-locations';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete the positions of finished trips and the coordinates of expired location shares';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $shares = LocationShare::query()
            ->whereIn('status', ['requested', 'active'])
            ->where('expires_at', '<=', now())
            ->update(['status' => 'ended', 'last_latitude' => null, 'last_longitude' => null]);

        $overTrips = DriverRoute::query()
            ->whereNotNull('last_latitude')
            ->where(fn (Builder $query) => $query
                ->where('is_trip_active', false)
                ->orWhereNull('last_position_at')
                ->orWhere('last_position_at', '<=', now()->subHours(DriverRoute::SILENT_TRIP_HOURS)));
        StreetPassenger::allGetOff((clone $overTrips)->pluck('driver_id'));
        $trips = $overTrips->update(DriverRoute::NO_LIVE_TRIP);

        $this->info("Expired shares ended: {$shares}. Finished trips cleared: {$trips}.");

        return self::SUCCESS;
    }
}
