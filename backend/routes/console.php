<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete login tokens that expired more than 24 hours ago (needs the scheduler: php artisan schedule:run every minute)
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Yearly leave credits (vacation 10, sick 10, others 10, special 1) for every employee.
// The days ADD UP: unused credits stay and the new year's days are added on top.
// It runs every day on purpose: each credit remembers the last year it was topped up (credit_year),
// so the first run of a new year adds that year exactly once, and a server that was off on
// January 1 (or for a whole year) catches up by itself. Needs the same scheduler as above.
Schedule::command('leave:grant-yearly-credits')->dailyAt('00:10')->withoutOverlapping();