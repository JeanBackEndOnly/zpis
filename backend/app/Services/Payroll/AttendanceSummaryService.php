<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\LeaveCredit;
use App\Models\LeaveDate;
use App\Models\OvertimeDetail;
use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollPeriod;
use App\Models\ScheduleBatch;
use App\Services\Attendance\DailyTimeRecordService;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attendance, leave, and overtime batch processor (step P3).
 *
 * Turns attendance logs, approved leave requests, and approved overtime records
 * into consolidated `payroll_attendance_summaries` per employee for a payroll period.
 */
class AttendanceSummaryService
{
    public function __construct(
        private readonly DailyTimeRecordService $dtrService,
        private readonly HolidayCalendar $holidayCalendar
    ) {
    }

    /**
     * Compute and store attendance summaries for a payroll period.
     * Can process all active employees or a single employee.
     *
     * @return Collection<int, PayrollAttendanceSummary>
     */
    public function process(PayrollPeriod $period, ?int $employeeId = null, ?Request $request = null): Collection
    {
        if (! $period->isComputable()) {
            throw new DomainException(
                "Attendance summary cannot be processed for a period that is \"{$period->status}\"."
            );
        }

        $from = $period->period_start->toDateString();
        $to   = $period->period_end->toDateString();

        // 1. Employees to process
        $query = EmployeeInformation::query()
            ->with([
                'user:id,first_name,middle_name,last_name,suffix,status',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
            ])
            ->whereHas('user', fn ($u) => $u->where('status', 'active'));

        if ($employeeId !== null) {
            $query->where('id', $employeeId);
        }

        $employees = $query->get();
        if ($employees->isEmpty()) {
            return collect();
        }

        $employeeIds = $employees->pluck('id')->all();

        // 2. Preload records in bulk to avoid N+1 queries during batch runs
        $logsByEmployee = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($list) => $list->groupBy(fn (Attendance $row) => substr((string) $row->date, 0, 10)));

        $shiftsByEmployee = EmployeeSchedule::query()
            ->with('schedule_template:id,schedule_from,schedule_to')
            ->whereIn('employee_schedule.employee_id', $employeeIds)
            ->where(function ($q) {
                $q->whereNull('employee_schedule.schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw(
                'COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?',
                [$from, $to]
            )
            ->orderBy('employee_schedule.id')
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($list) => $list->keyBy(fn (EmployeeSchedule $r) => ($r->schedule_date ?? $r->effective_date)->format('Y-m-d')));

        $leaveDaysByEmployee = LeaveDate::query()
            ->with('leave_detail')
            ->whereBetween('leave_date', [$from, $to])
            ->whereHas('leave_detail', function ($q) use ($employeeIds) {
                $q->whereIn('employee_id', $employeeIds)
                    ->where('leave_status', 'approve');
            })
            ->get()
            ->groupBy(fn (LeaveDate $d) => $d->leave_detail->employee_id)
            ->map(fn ($list) => $list->keyBy(fn (LeaveDate $d) => $d->leave_date->format('Y-m-d')));

        $overtimesByEmployee = OvertimeDetail::query()
            ->without('endorser')
            ->whereIn('employee_id', $employeeIds)
            ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
            ->whereBetween('overtime_date', [$from, $to])
            ->get()
            ->groupBy('employee_id');

        $leaveCreditsByEmployee = LeaveCredit::query()
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($list) => $list->keyBy('leave_type'));

        // Preload department holidays
        $deptIds = $employees->pluck('department_id')->filter()->unique()->all();
        $holidaysByDept = [];
        $holidaysByDept[0] = $this->holidayCalendar->between($from, $to, null);
        foreach ($deptIds as $dId) {
            $holidaysByDept[$dId] = $this->holidayCalendar->between($from, $to, $dId);
        }

        $now = now();
        $savedSummaries = collect();

        DB::transaction(function () use (
            $period,
            $employees,
            $from,
            $to,
            $logsByEmployee,
            $shiftsByEmployee,
            $leaveDaysByEmployee,
            $overtimesByEmployee,
            $leaveCreditsByEmployee,
            $holidaysByDept,
            $now,
            &$savedSummaries
        ) {
            foreach ($employees as $employee) {
                $preloaded = [
                    'logs'         => $logsByEmployee->get($employee->id, collect()),
                    'shifts'       => $shiftsByEmployee->get($employee->id, collect()),
                    'leaveDays'    => $leaveDaysByEmployee->get($employee->id, collect()),
                    'overtimes'    => $overtimesByEmployee->get($employee->id, collect())->groupBy(fn ($ot) => $ot->overtime_date->format('Y-m-d')),
                    'leaveCredits' => $leaveCreditsByEmployee->get($employee->id, collect()),
                    'holidays'     => $holidaysByDept[$employee->department_id] ?? $holidaysByDept[0],
                ];

                $dtrResult = $this->dtrService->forEmployee($employee, $from, $to, $preloaded);
                $totals    = $dtrResult['totals'];
                $rows      = $dtrResult['rows'];

                // Update or create summary
                $summary = PayrollAttendanceSummary::updateOrCreate(
                    [
                        'payroll_period_id' => $period->id,
                        'employee_id'       => $employee->id,
                    ],
                    [
                        'scheduled_days'            => $totals['scheduled_days'],
                        'present_days'              => $totals['days_present'],
                        'absent_days'               => $totals['absent_days'],
                        'paid_leave_days'           => $totals['paid_leave_days'],
                        'unpaid_leave_days'         => $totals['unpaid_leave_days'],
                        'regular_minutes'           => $totals['regular_minutes'],
                        'late_minutes'              => $totals['late_minutes'],
                        'undertime_minutes'         => $totals['undertime_minutes'],
                        'holiday_minutes'           => $totals['holiday_minutes'],
                        'rest_day_minutes'          => $totals['rest_day_minutes'],
                        'night_minutes'             => $totals['night_minutes'],
                        'approved_overtime_minutes' => $totals['overtime_minutes'],
                        'daily_breakdown'           => $rows,
                        'computed_at'               => $now,
                    ]
                );

                // Tag approved overtime with day_type and link to paying period
                $rowsByDate = collect($rows)->keyBy('date');
                $employeeOts = $overtimesByEmployee->get($employee->id, collect());

                foreach ($employeeOts as $ot) {
                    $otDate = $ot->overtime_date->format('Y-m-d');
                    $dayInfo = $rowsByDate->get($otDate);
                    $dayType = $dayInfo['day_type'] ?? DailyTimeRecordService::DAY_TYPE_ORDINARY;

                    $ot->update([
                        'day_type'          => $dayType,
                        'payroll_period_id' => $period->id,
                    ]);
                }

                $savedSummaries->push($summary);
            }
        });

        if ($request) {
            PayrollAudit::record(
                $request,
                PayrollAudit::COMPUTED,
                $period,
                [],
                [
                    'action_detail'   => 'attendance_summaries_processed',
                    'employees_count' => $savedSummaries->count(),
                ]
            );
        }

        return $savedSummaries;
    }
}