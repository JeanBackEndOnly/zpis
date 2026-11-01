<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\EmployeeSchedule;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\PayrollPeriod;
use App\Models\ScheduleBatch;
use App\Models\User;
use App\Support\Payroll\Money;
use Illuminate\Support\Collection;

/**
 * Payroll readiness check (step P3).
 *
 * Verifies that attendance, leave, overtime, schedules, salaries, and government IDs
 * are ready and clean before computing payroll for a period.
 *
 * Checks performed:
 *  1. Unresolved attendance inconsistencies (incomplete punches, missed in/out).
 *  2. Unreviewed edits (attendance edited by HR that needs verification).
 *  3. Pending leave requests falling inside the period dates.
 *  4. Pending overtime requests falling inside the period dates.
 *  5. Employees with no active schedule in the period.
 *  6. Employees with no salary or zero basic salary.
 *  7. Employees with missing government ID numbers (SSS, PhilHealth, Pag-IBIG, TIN).
 */
class PayrollReadinessService
{
    public function __construct(private readonly PayProfileService $payProfiles)
    {
    }

    /**
     * Run the readiness check for a payroll period.
     *
     * @return array{
     *     period: array<string, mixed>,
     *     is_ready: bool,
     *     summary: array<string, int>,
     *     issues: array<string, array<int, mixed>>
     * }
     */
    public function check(PayrollPeriod $period): array
    {
        $startStr = $period->period_start->toDateString();
        $endStr   = $period->period_end->toDateString();

        // Active employees to consider
        $activeEmployees = EmployeeInformation::query()
            ->with([
                'user:id,first_name,middle_name,last_name,suffix,status',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
                'employmentDetails',
                'payProfile',
            ])
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->get();

        $employeeIds = $activeEmployees->pluck('id')->all();

        // 1. Unresolved attendance inconsistencies (incomplete punches)
        $inconsistencies = Attendance::query()
            ->with(['employee_information.user:id,first_name,last_name'])
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$startStr, $endStr])
            ->where(function ($q) {
                // Time-in with no time-out
                $q->where(fn ($sub) => $sub->whereNotNull('time_in')->whereNull('time_out'))
                    // Time-out with no time-in
                    ->orWhere(fn ($sub) => $sub->whereNull('time_in')->whereNotNull('time_out'))
                    // Started lunch but never came back
                    ->orWhere(fn ($sub) => $sub->whereNotNull('time_out_am')->whereNull('time_in_pm'));
            })
            ->get()
            ->map(fn (Attendance $a) => [
                'employee_id'   => $a->employee_id,
                'employee_name' => $a->employee_information?->user?->full_name ?? "Employee #{$a->employee_id}",
                'date'          => $a->date,
                'time_in'       => $a->time_in,
                'time_out_am'   => $a->time_out_am,
                'time_in_pm'    => $a->time_in_pm,
                'time_out'      => $a->time_out,
                'issue'         => 'Incomplete punch (missing clock-in, clock-out, or lunch punch)',
            ])
            ->values()
            ->all();

        // 2. Unreviewed edits
        $unreviewedEdits = Attendance::query()
            ->with(['employee_information.user:id,first_name,last_name', 'editor:id,first_name,last_name'])
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$startStr, $endStr])
            ->where('is_edited', true)
            ->get()
            ->map(fn (Attendance $a) => [
                'employee_id'   => $a->employee_id,
                'employee_name' => $a->employee_information?->user?->full_name ?? "Employee #{$a->employee_id}",
                'date'          => $a->date,
                'edited_by'     => $a->editor?->full_name ?? 'HR',
                'edited_at'     => $a->edited_at?->toDateTimeString(),
                'edit_remark'   => $a->edit_remark,
            ])
            ->values()
            ->all();

        // 3. Pending leave requests
        $pendingLeave = LeaveDetail::query()
            ->with(['employee_information.user:id,first_name,last_name', 'leave_dates'])
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('leave_status', [LeaveDetail::STATUS_PENDING, LeaveDetail::STATUS_CANCELLATION_REQUESTED])
            ->whereHas('leave_dates', fn ($d) => $d->whereBetween('leave_date', [$startStr, $endStr]))
            ->get()
            ->map(fn (LeaveDetail $l) => [
                'leave_id'       => $l->id,
                'employee_id'    => $l->employee_id,
                'employee_name'  => $l->employee_information?->user?->full_name ?? "Employee #{$l->employee_id}",
                'leave_type'     => $l->leave_type,
                'leave_status'   => $l->leave_status,
                'number_of_days' => $l->number_of_days,
                'purpose'        => $l->purpose,
                'dates'          => $l->leave_dates->pluck('leave_date')->map(fn ($d) => substr((string) $d, 0, 10))->all(),
            ])
            ->values()
            ->all();

        // 4. Pending overtime requests
        $pendingOvertime = OvertimeDetail::query()
            ->with(['employee_information.user:id,first_name,last_name'])
            ->whereIn('employee_id', $employeeIds)
            ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
            ->whereBetween('overtime_date', [$startStr, $endStr])
            ->get()
            ->map(fn (OvertimeDetail $ot) => [
                'overtime_id'   => $ot->id,
                'employee_id'   => $ot->employee_id,
                'employee_name' => $ot->employee_information?->user?->full_name ?? "Employee #{$ot->employee_id}",
                'overtime_date' => $ot->overtime_date->toDateString(),
                'hours'         => $ot->total_hours,
                'reason'        => $ot->reason,
            ])
            ->values()
            ->all();

        // 5. Schedules check
        $scheduledEmployeeIds = EmployeeSchedule::query()
            ->whereIn('employee_id', $employeeIds)
            ->where(function ($q) {
                $q->whereNull('schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw(
                'COALESCE(schedule_date, effective_date) between ? and ?',
                [$startStr, $endStr]
            )
            ->pluck('employee_id')
            ->unique()
            ->all();

        $missingSchedule = [];
        $missingSalary   = [];
        $missingIds      = [];

        foreach ($activeEmployees as $emp) {
            $hasSchedule = in_array($emp->id, $scheduledEmployeeIds, true);
            if (! $hasSchedule) {
                $missingSchedule[] = [
                    'employee_id'   => $emp->id,
                    'employee_name' => $emp->user?->full_name ?? "Employee #{$emp->id}",
                    'department'    => $emp->department?->department_name,
                    'issue'         => 'No approved schedule assigned in this payroll period.',
                ];
            }

            // Completeness check for salary & IDs
            $profile = $emp->payProfile ?? $this->payProfiles->profileOrDefault($emp);
            $salaryRow = $this->payProfiles->rateInForce($emp, $endStr);

            if ($salaryRow === null) {
                $missingSalary[] = [
                    'employee_id'   => $emp->id,
                    'employee_name' => $emp->user?->full_name ?? "Employee #{$emp->id}",
                    'department'    => $emp->department?->department_name,
                    'issue'         => 'No salary set in employment profile.',
                ];
            } elseif ($salaryRow->salary_type !== 'Commission' && Money::isZero($salaryRow->basic_salary)) {
                $missingSalary[] = [
                    'employee_id'   => $emp->id,
                    'employee_name' => $emp->user?->full_name ?? "Employee #{$emp->id}",
                    'department'    => $emp->department?->department_name,
                    'issue'         => 'Basic salary is set to 0.00.',
                ];
            }

            // Government IDs
            $missing = [];
            if ($profile->sss_applicable && empty(trim((string) $emp->sss_no))) {
                $missing[] = 'SSS';
            }
            if ($profile->philhealth_applicable && empty(trim((string) $emp->philhealth_no))) {
                $missing[] = 'PhilHealth';
            }
            if ($profile->pagibig_applicable && empty(trim((string) $emp->pagibig_no))) {
                $missing[] = 'Pag-IBIG';
            }
            if ($profile->tax_setting === EmployeePayProfile::TAX_WITHHOLDING && empty(trim((string) $emp->tin_no))) {
                $missing[] = 'TIN';
            }

            if (! empty($missing)) {
                $missingIds[] = [
                    'employee_id'   => $emp->id,
                    'employee_name' => $emp->user?->full_name ?? "Employee #{$emp->id}",
                    'department'    => $emp->department?->department_name,
                    'missing_ids'   => $missing,
                    'issue'         => 'Missing government IDs: ' . implode(', ', $missing) . '.',
                ];
            }
        }

        // Blocking issues: unresolved attendance errors, pending leave/overtime, missing salary
        $blockingCount = count($inconsistencies) + count($pendingLeave) + count($pendingOvertime) + count($missingSalary);
        $warningCount  = count($unreviewedEdits) + count($missingSchedule) + count($missingIds);

        $isReady = ($blockingCount === 0);

        return [
            'period'   => [
                'id'           => $period->id,
                'period_start' => $startStr,
                'period_end'   => $endStr,
                'status'       => $period->status,
            ],
            'is_ready' => $isReady,
            'summary'  => [
                'total_active_employees'           => $activeEmployees->count(),
                'attendance_inconsistencies_count' => count($inconsistencies),
                'unreviewed_edits_count'           => count($unreviewedEdits),
                'pending_leave_count'              => count($pendingLeave),
                'pending_overtime_count'           => count($pendingOvertime),
                'missing_schedule_count'           => count($missingSchedule),
                'missing_salary_count'             => count($missingSalary),
                'missing_ids_count'                => count($missingIds),
                'blocking_issues_count'            => $blockingCount,
                'warnings_count'                   => $warningCount,
            ],
            'issues'   => [
                'attendance_inconsistencies' => $inconsistencies,
                'unreviewed_edits'           => $unreviewedEdits,
                'pending_leave'              => $pendingLeave,
                'pending_overtime'           => $pendingOvertime,
                'missing_schedule'           => $missingSchedule,
                'missing_salary'             => $missingSalary,
                'missing_ids'                => $missingIds,
            ],
        ];
    }
}