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
