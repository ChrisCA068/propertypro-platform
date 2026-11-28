<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('investments:release-expired')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('plots:release-expired')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('commissions:mature-pending')->hourly()->withoutOverlapping();
Schedule::command('onboarding:prune-expired')->daily()->withoutOverlapping();
