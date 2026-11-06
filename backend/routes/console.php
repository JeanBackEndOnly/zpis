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

// ---------------------------------------------------------------------------------------------------------------------
// Payroll scheduled jobs (step X2). All of them need the same scheduler as above. Settings: config/payroll_reminders.php
// ---------------------------------------------------------------------------------------------------------------------

// Daily absence marker: right after midnight, so yesterday is over. Keeps the attendance summaries of the open payroll
// periods up to date (absences, days present, leave, late and undertime). It never changes a period that is not Open.
Schedule::command('payroll:mark-absences')->dailyAt('00:30')->withoutOverlapping();

// Cut-off reminder (Payroll and the Heads) and payroll table reminder (Admin and Payroll). Each person is told once per
// reminder, so running it every morning never repeats an alert.
Schedule::command('payroll:send-reminders')->dailyAt('07:30')->withoutOverlapping();

// Scheduled backup of the database and the payslip files, with a retention period. Turn it off with BACKUP_ENABLED=false.
Schedule::command('zpis:backup')
    ->dailyAt((string) config('payroll_reminders.backup.time', '01:30'))
    ->withoutOverlapping()
    ->when(fn () => (bool) config('payroll_reminders.backup.enabled', true));