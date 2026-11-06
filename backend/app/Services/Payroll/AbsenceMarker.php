<?php

namespace App\Services\Payroll;

use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollPeriod;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The daily absence marker (step X2).
 *
 * Absence is never stored as an attendance row: a scheduled day with no log, no approved leave and no paying holiday
 * simply counts as absent when the attendance of a period is processed (step P3). The attendance table needs a time-in
 * on every row, and a made-up row would also be counted as a day present in the DTR, so the marker does not write
 * attendance rows.
 *
 * What it does instead, once a day (shortly after midnight, so yesterday is over): for every OPEN payroll period whose
 * attendance Payroll has already processed, it recalculates the summaries with the same rules as P3, so the absences
 * (and the days present, leave days, late and undertime) of yesterday are marked in the summaries and Payroll sees them
 * without pressing "Process attendance" again.
 *
 * What it never touches:
 *  - a period that is not Open (a Computed period is frozen until Payroll processes it again; Under Review,
 *    Approved and Released periods are locked)
 *  - a period nobody has processed yet (Payroll's "Process attendance" creates the summaries)
 *  - overtime minutes (those come from approved requests and are only settled when Payroll processes the period)
 *  - a period that is being computed right now
 */
class AbsenceMarker
{
    public function __construct(private readonly AttendanceProcessor $attendance)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | Pure helpers (tested without a database)
    |--------------------------------------------------------------------------
    */

    /** The summary columns the marker keeps up to date: all of them except the overtime minutes. */
    public static function trackedKeys(): array
    {
        return array_values(array_diff(PayrollAttendanceSummary::NUMBERS, ['overtime_minutes']));
    }

    /**
     * Which tracked numbers differ.
     *
     * @param  array<string, int>  $old
     * @param  array<string, int>  $new
     * @return array<string, array{0: int, 1: int}> column => [old, new]
     */
    public static function changes(array $old, array $new): array
    {
        $changes = [];

        foreach (self::trackedKeys() as $key) {
            $before = (int) ($old[$key] ?? 0);
            $after  = (int) ($new[$key] ?? 0);

            if ($before !== $after) {
                $changes[$key] = [$before, $after];
            }
        }

        return $changes;
    }

    /*
    |--------------------------------------------------------------------------
    | The job
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{periods: int, employees: int, new_absent_days: int}
     *         periods refreshed, summaries that changed, and the absent days that were added
     */
    public function run(?Carbon $today = null): array
    {
        $today ??= Carbon::today();

        $periods = PayrollPeriod::query()
            ->where('status', PayrollPeriod::STATUS_OPEN)
            ->whereDate('period_start', '<=', $today->toDateString())
            ->orderBy('period_start')
            ->get();

        $result = ['periods' => 0, 'employees' => 0, 'new_absent_days' => 0];

        foreach ($periods as $period) {
            if (PayrollRunProgress::isActive($period->id)) {
                continue;
            }

            $done = $this->refresh($period, $today);

            if ($done === null) {
                continue;
            }

            $result['periods']++;
            $result['employees']       += $done['employees'];
            $result['new_absent_days'] += $done['new_absent_days'];
        }

        return $result;
    }

    /**
     * @return array{employees: int, new_absent_days: int}|null  null when the period has no summaries yet
     */
    private function refresh(PayrollPeriod $period, Carbon $today): ?array
    {
        $summaries = PayrollAttendanceSummary::query()
            ->where('payroll_period_id', $period->id)
            ->get()
            ->keyBy('employee_id');

        if ($summaries->isEmpty()) {
            return null;
        }

        $from = $period->period_start->copy()->startOfDay();
        $to   = $period->period_end->copy()->startOfDay();

        return DB::transaction(function () use ($period, $summaries, $from, $to, $today) {
            $updated = 0;
            $added   = 0;

            foreach ($this->attendance->employees($period) as $employee) {
                $row = $summaries->get($employee->id);

                if ($row === null) {
                    continue;
                }

                $new = Arr::only(
                    $this->attendance->summarize($employee->id, $employee->department_id, $from, $to, $today),
                    self::trackedKeys()
                );

                $changes = self::changes($row->only(self::trackedKeys()), $new);

                if ($changes === []) {
                    continue;
                }

                $added += max(0, (int) ($new['absent_days'] ?? 0) - (int) $row->absent_days);

                $row->forceFill($new + ['computed_at' => now()])->save();
                $updated++;
            }

            if ($updated > 0) {
                $request = Request::create('/payroll/absences', 'POST');
                $request->setUserResolver(fn () => null);

                // A job of the system, not an admin override: the flag is switched off on purpose
                PayrollAudit::record(
                    $request,
                    PayrollAudit::ATTENDANCE_PROCESSED,
                    $period,
                    null,
                    ['employees_updated' => $updated, 'new_absent_days' => $added, 'as_of' => $today->toDateString()],
                    'Daily absence marker',
                    false,
                );
            }

            return ['employees' => $updated, 'new_absent_days' => $added];
        });
    }
}