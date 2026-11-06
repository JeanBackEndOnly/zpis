<?php

namespace App\Console\Commands;

use App\Services\Payroll\PayrollReminderService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/** Payroll step X2: the cut-off reminder (Payroll and Heads) and the payroll table reminder (Admin and Payroll). */
class SendPayrollReminders extends Command
{
    protected $signature = 'payroll:send-reminders
                            {--only= : Send only one kind: cutoff or tables}
                            {--date= : Pretend today is this date, for testing (Y-m-d)}';

    protected $description = 'Send the payroll cut-off reminder and the payroll table reminder';

    public function handle(PayrollReminderService $reminders): int
    {
        $only = $this->option('only');

        if ($only !== null && ! in_array($only, ['cutoff', 'tables'], true)) {
            $this->error('The --only value must be "cutoff" or "tables".');

            return self::FAILURE;
        }

        $now = null;

        if ($this->option('date')) {
            try {
                $now = Carbon::parse((string) $this->option('date'))->startOfDay()->setTime(7, 30);
            } catch (Throwable) {
                $this->error('The --date value must look like 2026-11-06.');

                return self::FAILURE;
            }
        }

        if ($only === null || $only === 'cutoff') {
            $cutoff = $reminders->cutoffReminders($now);
            $this->info("Cut-off reminders: {$cutoff['periods']} period(s) due, {$cutoff['notifications']} notification(s) sent.");
        }

        if ($only === null || $only === 'tables') {
            $tables = $reminders->tableReminders($now);
            $this->info("Table reminders: {$tables['warnings']} warning(s), {$tables['notifications']} notification(s) sent.");
        }

        return self::SUCCESS;
    }
}