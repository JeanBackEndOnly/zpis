<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;

/**
 * The attendance lock (step H3): attendance on a date inside an approved, released or closed payroll
 * period has been paid, so HR cannot change it. Corrections go through a payroll adjustment in the next
 * period. Admin can override with a reason (and that is logged).
 */
class AttendanceLock
{
    /** The approved, released or closed period that holds this date, or null. */
    public function lockingPeriod(string $date): ?PayrollPeriod
    {
        return PayrollPeriod::query()
            ->locked()
            ->containingDate(substr($date, 0, 10))
            ->first();
    }

    public function isLocked(string $date): bool
    {
        return $this->lockingPeriod($date) !== null;
    }

    /** The message HR sees when the date is locked. */
    public static function message(PayrollPeriod $period): string
    {
        return 'This attendance is inside the payroll period of '
            . $period->period_start->format('M j') . ' to ' . $period->period_end->format('M j, Y')
            . ', which is already ' . strtolower($period->status) . '. It can no longer be edited. '
            . 'Ask Payroll to correct it with an adjustment in the next period.';
    }
}