<?php

namespace App\Console\Commands;

use App\Services\Payroll\AbsenceMarker;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/** Payroll step X2: the daily absence marker. */
class MarkPayrollAbsences extends Command
{
    protected $signature = 'payroll:mark-absences
                            {--date= : Pretend today is this date, for testing (Y-m-d)}';

    protected $description = 'Mark the absences of yesterday in the attendance summaries of the open payroll periods';

    public function handle(AbsenceMarker $marker): int
    {
        $today = null;

        if ($this->option('date')) {
            try {
                $today = Carbon::parse((string) $this->option('date'))->startOfDay();
            } catch (Throwable) {
                $this->error('The --date value must look like 2026-11-06.');

                return self::FAILURE;
            }
        }

        $result = $marker->run($today);

        $this->info(
            "Periods refreshed: {$result['periods']}. Summaries updated: {$result['employees']}. "
            . "New absent days: {$result['new_absent_days']}."
        );

        return self::SUCCESS;
    }
}