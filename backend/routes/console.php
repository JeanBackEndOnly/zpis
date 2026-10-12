<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete login tokens that expired more than 24 hours ago (needs the scheduler: php artisan schedule:run every minute)
Schedule::command('sanctum:prune-expired --hours=24')->daily();