<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('games:advance-expired')->everySecond()->withoutOverlapping();
Schedule::command('cards:resolve-expired')->everySecond()->withoutOverlapping();
// Computer players run in the background so that they never delay the phase timers.
Schedule::command('games:play-bots')->everySecond()->withoutOverlapping()->runInBackground();
