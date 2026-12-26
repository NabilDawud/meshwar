<?php

namespace App\Console\Commands;

use App\Models\StreetPassenger;
use App\Services\GazaTime;
use Illuminate\Console\Command;

class ForgetPassengersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'meshwar:forget-passengers';

    /**
     * @var string
     */
    protected $description = 'Delete the names and phone numbers of older street passengers; the amounts stay';

    public function handle(): int
    {
        $forgotten = StreetPassenger::withTrashed()
            ->whereDate('travel_date', '<=', GazaTime::today()->subDays(StreetPassenger::CONTACT_DAYS))
            ->where(fn ($query) => $query->whereNotNull('name')->orWhereNotNull('phone'))
            ->update(['name' => null, 'phone' => null]);

        $this->info("Names and numbers deleted: {$forgotten}.");

        return self::SUCCESS;
    }
}
