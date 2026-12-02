<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('rankpulse:collect')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('rankpulse:collect-ai')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('rankpulse:send-reports')->hourly()->withoutOverlapping();
Schedule::command('rankpulse:send-rank-alerts')->dailyAt('08:00')->withoutOverlapping();
