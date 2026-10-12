<?php

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceInconsistencyDetector;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class CheckAttendanceInconsistencies extends Command
{
    protected $signature = 'attendance:check-inconsistencies
                            {--days= : How many past days to re-check (default: ATTENDANCE_ALERT_LOOKBACK_DAYS)}
                            {--at= : Pretend it is this date and time, for testing (Y-m-d H:i)}';

    protected $description = 'Detect missed time-ins, missed time-outs and early logouts, and notify the people concerned';

    public function handle(AttendanceInconsistencyDetector $detector): int
    {
        $now = null;

        if ($this->option('at')) {
            try {
                $now = Carbon::parse((string) $this->option('at'));
            } catch (Throwable) {
                $this->error('The --at value must look like 2026-10-12 18:30.');

                return self::FAILURE;
            }
        }

        $days = $this->option('days') !== null ? (int) $this->option('days') : null;

        $result = $detector->run($now, $days);

        $this->info("Inconsistencies found: {$result['incidents']}. New notifications sent: {$result['notifications']}.");

        return self::SUCCESS;
    }
}