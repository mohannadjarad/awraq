<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic email reminders (day 3 / 7 / 14) for active requests.
Schedule::command('reminders:send')->everyFifteenMinutes()->withoutOverlapping();

// Trial-ending reminder email to office owners (3 days before the trial ends).
Schedule::command('billing:notify-trial-ending')->hourly()->withoutOverlapping();
