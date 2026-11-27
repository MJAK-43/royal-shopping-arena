<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A lock left by a run interrupted by a restart expires after one minute instead of 24 hours.
Schedule::command('games:advance-expired')->everySecond()->withoutOverlapping(1);
Schedule::command('cards:resolve-expired')->everySecond()->withoutOverlapping(1);
// Computer players run in the background so that they never delay the phase timers.
Schedule::command('games:play-bots')->everySecond()->withoutOverlapping(1)->runInBackground();
