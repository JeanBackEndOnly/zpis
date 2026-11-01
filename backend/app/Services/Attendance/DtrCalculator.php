<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\EmployeeSchedule;
use App\Models\LeaveDate;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\ScheduleBatch;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * The Daily Time Record of one employee for a date range (step P3).
 *
 * One place does the calculation, so the Admin and HR DTR screen and Payroll show the same numbers.
 * (It used to live inside the Admin attendance controller.)
 *
 * Each row also says whether the day was scheduled ("scheduled", "shift_from", "shift_to") and whether
 * the employee was on approved leave ("on_leave"). Payroll needs these to tell an absence from a rest day.
 */
class DtrCalculator
{
    /**
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, int>}
     */
    public function calculate(int $employeeId, Carbon $from, Carbon $to): array
    {
        $fromDate = $from->toDateString();
        $toDate   = $to->toDateString();

        $logs = Attendance::query()
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Attendance $row) => substr((string) $row->date, 0, 10));

        // Days covered by an approved leave (so a missing log is not mistaken for an absence)
        $leaveDays = LeaveDate::query()
            ->whereBetween('leave_date', [$fromDate, $toDate])
            ->whereHas('leave_detail', function ($q) use ($employeeId) {
                $q->where('employee_id', $employeeId)
                    ->where('leave_status', LeaveDetail::STATUS_APPROVED);
            })
            ->get()
            ->map(fn ($d) => $d->leave_date->format('Y-m-d'))
            ->flip();

        // Approved overtime requests of the employee, in minutes per day.
        // Only requests with the status "approved" count (pending, disapproved and cancelled ones do not).
        $overtimeMinutes = OvertimeDetail::query()
            ->without('endorser')
            ->select(['overtime_date', 'total_hours'])
            ->where('employee_id', $employeeId)
            ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
            ->whereBetween('overtime_date', [$fromDate, $toDate])
            ->get()
            ->groupBy(fn (OvertimeDetail $overtime) => $overtime->overtime_date->format('Y-m-d'))
            ->map(fn ($group) => (int) round($group->sum('total_hours') * 60));

        // The official shift of each day (same rule as the attendance alerts): a row assigned directly,
        // or a row of an approved schedule request. It applies to its schedule_date, else its effective_date.
        // Ordered by id, so when a day has two rows the newest one wins.
        $shifts = EmployeeSchedule::query()
            ->with('schedule_template:id,schedule_from,schedule_to')
            ->where('employee_schedule.employee_id', $employeeId)
            ->where(function ($q) {
                $q->whereNull('employee_schedule.schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw(
                'COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?',
                [$fromDate, $toDate]
            )
            ->orderBy('employee_schedule.id')
            ->get()
            ->keyBy(fn (EmployeeSchedule $row) => ($row->schedule_date ?? $row->effective_date)->format('Y-m-d'));

        $breakMinutes = (int) config('attendance.break_minutes', 60);
        $breakAfter   = (int) config('attendance.break_deduct_after_minutes', 300);

        $rows   = [];
        $totals = [
            'days_present'         => 0,
            'late_count'           => 0,
            'late_minutes'         => 0,
            'undertime_count'      => 0,
            'undertime_minutes'    => 0,
            'leave_days'           => 0,
            'worked_minutes'       => 0, // same as regular_minutes
            'regular_minutes'      => 0,
            'break_minutes'        => 0,
            'beyond_shift_minutes' => 0,
            'overtime_minutes'     => 0,
            'total_minutes'        => 0, // regular + approved overtime
        ];

        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date     = $day->toDateString();
            $log      = $logs->get($date)?->first();
            $template = $shifts->get($date)?->schedule_template;

            $hours = null;
            if ($log && $log->time_in && $log->time_out) {
                $hours = WorkHours::calculate(
                    $date,
                    $log->time_in,
                    $log->time_out,
                    $template?->schedule_from,
                    $template?->schedule_to,
                    $breakMinutes,
                    $breakAfter,
                    $log->time_out_am,
                    $log->time_in_pm,
                );
            }

            $regular = $hours['regular_minutes'] ?? null;

            if ($log) {
                $totals['days_present']++;
                $totals['late_minutes'] += (int) $log->late_minutes;
                $totals['undertime_minutes'] += (int) $log->undertime_minutes;
                $totals['regular_minutes'] += $regular ?? 0;
                $totals['break_minutes'] += $hours['break_minutes'] ?? 0;
                $totals['beyond_shift_minutes'] += $hours['beyond_shift_minutes'] ?? 0;
                if ((int) $log->late_minutes > 0 || $log->attendance_status === 'late') {
                    $totals['late_count']++;
                }
                if ((int) $log->undertime_minutes > 0 || $log->attendance_status === 'undertime') {
                    $totals['undertime_count']++;
                }
            } elseif ($leaveDays->has($date)) {
                $totals['leave_days']++;
            }

            $overtime = (int) ($overtimeMinutes->get($date) ?? 0);
            $totals['overtime_minutes'] += $overtime;

            $rows[] = [
                'date'                 => $date,
                'day'                  => $day->format('D'),
                'time_in'              => $log?->time_in,
                'time_out_am'          => $log?->time_out_am,
                'time_in_pm'           => $log?->time_in_pm,
                'time_out'             => $log?->time_out,
                'time_in_method'       => $log?->time_in_method,
                'time_out_method'      => $log?->time_out_method,
                'status'               => $log?->attendance_status ?? ($leaveDays->has($date) ? 'leave' : null),
                'late_minutes'         => (int) ($log?->late_minutes ?? 0),
                'undertime_minutes'    => (int) ($log?->undertime_minutes ?? 0),
                'raw_minutes'          => $hours['raw_minutes'] ?? null,
                'break_minutes'        => $hours['break_minutes'] ?? null,
                'regular_minutes'      => $regular,
                'beyond_shift_minutes' => $hours['beyond_shift_minutes'] ?? null,
                'worked_minutes'       => $regular,
                'overtime_minutes'     => $overtime,
                'is_edited'            => (bool) ($log?->is_edited ?? false),
                'edit_remark'          => $log?->edit_remark,
                // Used by payroll (step P3)
                'scheduled'            => $shifts->has($date),
                'shift_from'           => $template?->schedule_from,
                'shift_to'             => $template?->schedule_to,
                'on_leave'             => $leaveDays->has($date),
            ];
        }

        $totals['worked_minutes'] = $totals['regular_minutes'];
        $totals['total_minutes']  = $totals['regular_minutes'] + $totals['overtime_minutes'];

        return ['rows' => $rows, 'totals' => $totals];
    }
}