<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\Payroll\PayrollAudit;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Enforces attendance lock for approved and released payroll periods (steps P3 and H3).
 *
 * Rules:
 *  - Dates inside an Approved, Released, or Closed payroll period are locked.
 *  - HR is blocked from editing attendance inside a locked period.
 *  - Admin can override with a required reason; every override is logged to the audit trail.
 *  - On period approval/release, attendance records are locked and linked to the period.
 */
class AttendanceLockService
{
    /**
     * Check if a given calendar date is inside a locked payroll period.
     */
    public function isDateLocked(CarbonInterface|string $date): bool
    {
        return $this->getLockingPeriod($date) !== null;
    }

    /**
     * Get the locking payroll period for a given date, or null.
     */
    public function getLockingPeriod(CarbonInterface|string $date): ?PayrollPeriod
    {
        $day = is_string($date) ? Carbon::parse($date)->toDateString() : $date->toDateString();

        return PayrollPeriod::query()
            ->locked()
            ->containingDate($day)
            ->first();
    }

    /**
     * Asserts that a date is not locked.
     * If locked and an Admin provides an override reason, the override is permitted and audited.
     *
     * @throws DomainException when locked and not authorized or missing override reason.
     */
    public function assertDateNotLocked(
        CarbonInterface|string $date,
        ?User $user = null,
        ?string $overrideReason = null,
        ?Request $request = null
    ): void {
        $lockingPeriod = $this->getLockingPeriod($date);

        if ($lockingPeriod === null) {
            return;
        }

        $day = is_string($date) ? Carbon::parse($date)->toDateString() : $date->toDateString();

        // Admin override with required reason
        if ($user && $user->isAdmin()) {
            if (empty(trim((string) $overrideReason))) {
                throw new DomainException(
                    "Attendance on {$day} falls inside the approved payroll period (#{$lockingPeriod->id}). An admin override reason is required."
                );
            }

            if ($request) {
                PayrollAudit::record(
                    $request,
                    PayrollAudit::ATTENDANCE_OVERRIDE,
                    $lockingPeriod,
                    ['locked_date' => $day],
                    ['override_by' => $user->id, 'override_reason' => $overrideReason],
                    $overrideReason
                );
            }

            return;
        }

        throw new DomainException(
            "Attendance on {$day} cannot be edited because it is inside an approved or released payroll period (#{$lockingPeriod->id}: {$lockingPeriod->period_start} to {$lockingPeriod->period_end}). Corrections must go through a payroll adjustment in the next open period."
        );
    }

    /**
     * Locks all attendance records for dates inside the period and links them.
     */
    public function lockPeriod(PayrollPeriod $period): int
    {
        return DB::transaction(function () use ($period) {
            return Attendance::query()
                ->whereBetween('date', [$period->period_start->toDateString(), $period->period_end->toDateString()])
                ->update([
                    'is_locked'         => true,
                    'payroll_period_id' => $period->id,
                ]);
        });
    }

    /**
     * Unlocks attendance records when a period is reopened.
     */
    public function unlockPeriod(PayrollPeriod $period): int
    {
        return DB::transaction(function () use ($period) {
            return Attendance::query()
                ->where('payroll_period_id', $period->id)
                ->update([
                    'is_locked'         => false,
                    'payroll_period_id' => null,
                ]);
        });
    }
}