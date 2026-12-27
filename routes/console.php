<?php

use App\Models\DemoBooking;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('meshwar:forget-locations')->everyFiveMinutes();
Schedule::command('meshwar:forget-passengers')->hourly();
Schedule::command('model:prune', ['--model' => [DemoBooking::class]])->hourly();

// In the background, so a slow push service never delays the tasks above
Schedule::command('queue:work database --stop-when-empty --sleep=0')->everyMinute()->runInBackground();
Schedule::command('queue:prune-failed --hours=24')->daily();
