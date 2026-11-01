<?php

namespace App\Services\Payroll;

use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\OvertimeDetail;
use App\Models\PayrollAdjustment;
use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\ScheduleBatch;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Payroll step P5: gathers everything one employee's pay depends on, runs the PayrollCalculator and saves
 * the result (payroll_details + payroll_detail_items) with a snapshot of the rates and rules used.
 *
 *   $result = app(PayrollComputationService::class)->computePeriod($period, null, $request);
 *   $result['computed']   Collection of PayrollDetail
 *   $result['skipped']    [employee_id => reason]   (no attendance summary, no salary)
 *
 * Needs: attendance processed for the period (P3), a salary (P1), the tables (A3) and settings (A1).
 * Recomputing replaces the old lines of the employee. Held employees are computed too but are left out
 * of the period totals. The period moves Open -> Computed on the first successful compute.
 *
 * Overtime day type (ordinary, rest_day, regular_holiday, ...) is worked out here from the holiday calendar
 * and the employee's schedule, because the overtime request only stores the date.
 */
class PayrollComputationService
{
    public function __construct(
        private readonly AttendanceProcessor $attendance,
        private readonly PayProfileService $profiles,
        private readonly PayrollSettings $settings,
        private readonly PayrollTableLookup $tables,
        private readonly DeductionService $deductions,
        private readonly HolidayCalendar $holidays,
        private readonly PayrollCalculator $calculator,
    ) {
    }

    /**
     * @param  array<int, int>|null  $employeeIds  null = every employee paid in the period
     * @return array{computed: Collection<int, PayrollDetail>, skipped: array<int, string>}
     *
     * @throws DomainException when the period can no longer be computed
     */
    public function computePeriod(PayrollPeriod $period, ?array $employeeIds = null, ?Request $request = null): array
    {
        $this->assertComputable($period);

        $employees = $this->attendance->employees($period);

        if ($employeeIds !== null) {
            $employees = $employees->whereIn('id', $employeeIds)->values();
        }

        $context   = $this->context($period);
        $userId    = $request?->user()?->id;
        $recompute = $period->details()->exists();
        $computed  = collect();
        $skipped   = [];

        DB::transaction(function () use ($period, $employees, $context, $userId, $recompute, $request, $computed, &$skipped) {
            foreach ($employees as $employee) {
                try {
                    $computed->push($this->computeOne($period, $employee, $context, $userId));
                } catch (DomainException $e) {
                    $skipped[$employee->id] = $e->getMessage();
                }
            }

            if ($computed->isEmpty()) {
                return;
            }

            $this->refreshTotals($period);

            if ($period->status === PayrollPeriod::STATUS_OPEN) {
                $period->transitionTo(PayrollPeriod::STATUS_COMPUTED);
            }

            if ($request) {
                PayrollAudit::record(
                    $request,
                    $recompute ? PayrollAudit::RECOMPUTED : PayrollAudit::COMPUTED,
                    $period,
                    null,
                    [
                        'employees' => $computed->count(),
                        'skipped'   => count($skipped),
                        'gross'     => (string) $period->total_gross,
                        'net'       => (string) $period->total_net,
                    ],
                );
            }
        });

        return ['computed' => $computed, 'skipped' => $skipped];
    }

    /** Compute (or recompute) one employee. */
    public function computeEmployee(PayrollPeriod $period, EmployeeInformation $employee, ?Request $request = null): PayrollDetail
    {
        $result = $this->computePeriod($period, [$employee->id], $request);

        if ($result['computed']->isEmpty()) {
            throw new DomainException($result['skipped'][$employee->id] ?? 'This employee is not paid in this period.');
        }

        return $result['computed']->first();
    }

    /*
    |--------------------------------------------------------------------------
    | One employee
    |--------------------------------------------------------------------------
    */

    /** @param array<string, mixed> $ctx */
    private function computeOne(PayrollPeriod $period, EmployeeInformation $employee, array $ctx, ?int $userId): PayrollDetail
    {
        /** @var PayrollAttendanceSummary|null $summary */
        $summary = $ctx['summaries']->get($employee->id);

        if (! $summary) {
            throw new DomainException('Attendance has not been processed for this employee (step P3).');
        }

        $start = $period->period_start->toDateString();
        $end   = $ctx['end'];
        $rate  = $this->profiles->rateInForce($employee, $end);

        if (! $rate) {
            throw new DomainException('No salary on file for this period.');
        }

        $profile = $this->profiles->profileOrDefault($employee);
        $rates   = $this->profiles->rates($rate, $end);
        $type    = (string) $rate->salary_type;
        $divisor = $ctx['settings']['working_days_divisor'];

        // The salary the SSS, PhilHealth and Pag-IBIG brackets are looked up with
        $monthly = match ($type) {
            'Monthly'       => Money::round($rate->basic_salary),
            'Daily', 'Hour' => Money::div(Money::mul($rates['daily_rate'], $divisor), 12),
            default         => null,
        };

        $contributions = [];
        $gaps          = [];

        foreach (['sss' => 'sss_applicable', 'philhealth' => 'philhealth_applicable', 'pagibig' => 'pagibig_applicable'] as $agency => $flag) {
            if (! $profile->{$flag} || $monthly === null) {
                $contributions[$agency] = null;
                continue;
            }

            $found = $this->tables->contribution($agency, $monthly, $end);

            if ($found === null) {
                $gaps[] = $agency;
            }

            $contributions[$agency] = $found ? ['employee' => $found['employee'], 'employer' => $found['employer']] : null;
        }

        $taxRowId  = null;
        $taxLookup = function (string $taxable) use ($period, $end, &$taxRowId) {
            $row      = $this->tables->taxRow((string) $period->period_type, $taxable, $end);
            $taxRowId = $row?->id;

            return $row?->taxFor($taxable);
        };

        $periodType = (string) $period->period_type;
        $position   = $periodType === PayrollPeriod::TYPE_SEMI_MONTHLY
            ? ($period->period_end->day <= $ctx['settings']['cutoff_first_end_day'] ? 'first' : 'second')
            : 'only';

        $input = [
            'salary_type'         => $type,
            'basic_salary'        => Money::round($rate->basic_salary),
            'daily_rate'          => $rates['daily_rate'],
            'hourly_rate'         => $rates['hourly_rate'],
            'salary_segments'     => $type === 'Monthly' ? $this->segments($employee, $start, $end) : null,
            'period_type'         => $periodType,
            'period_start'        => $start,
            'period_end'          => $end,
            'cutoff_position'     => $position,
            'employment_start'    => $employee->date_hired ? substr((string) $employee->date_hired, 0, 10) : null,
            'employment_end'      => $profile->separation_date?->toDateString(),
            'hours_per_day'       => $ctx['settings']['hours_per_day'],
            'late_undertime'      => $ctx['settings']['late_undertime_treatment'],
            'contribution_timing' => $ctx['settings']['contribution_timing'],
            'deduction_priority'  => $ctx['settings']['deduction_priority'],
            'multipliers'         => $ctx['multipliers'],
            'summary'             => $summary->only(PayrollAttendanceSummary::NUMBERS),
            'overtime'            => $this->overtimeByDayType($employee, $ctx),
            'contributions'       => $contributions,
            'table_gaps'          => $gaps,
            'tax_exempt'          => $profile->tax_setting === EmployeePayProfile::TAX_EXEMPT,
            'tax_lookup'          => $taxLookup,
            'adjustments'         => $this->adjustments($employee->id, $ctx),
            'loans'               => $this->loans($employee->id, $period),
        ];

        $result = $this->calculator->calculate($input);

        return $this->save($period, $employee, $type, $input, $result, $ctx, $taxRowId, $userId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $ctx
     */
    private function save(
        PayrollPeriod $period,
        EmployeeInformation $employee,
        string $type,
        array $input,
        array $result,
        array $ctx,
        ?int $taxRowId,
        ?int $userId,
    ): PayrollDetail {
        $detail = PayrollDetail::query()->firstOrNew([
            'employee_id'       => $employee->id,
            'payroll_period_id' => $period->id,
        ]);

        if (in_array($detail->status, [PayrollDetail::STATUS_APPROVED, PayrollDetail::STATUS_RELEASED], true)) {
            throw new DomainException('This result is already approved or released.');
        }

        $snapshot = [
            'version'          => PayrollCalculator::VERSION,
            'period'           => ['start' => $input['period_start'], 'end' => $input['period_end'], 'type' => $input['period_type']],
            'salary'           => ['type' => $type, 'basic_salary' => $input['basic_salary'], 'segments' => $input['salary_segments']],
            'rates'            => ['daily' => $input['daily_rate'], 'hourly' => $input['hourly_rate']],
            'settings'         => Arr::only($ctx['settings'], [
                'working_days_divisor', 'hours_per_day', 'late_undertime_treatment',
                'contribution_timing', 'deduction_priority', 'cutoff_first_end_day',
            ]),
            'multipliers'      => $ctx['multipliers'],
            'attendance'       => $input['summary'],
            'overtime_minutes' => $input['overtime'],
            'contributions'    => $input['contributions'],
            'tax_row_id'       => $taxRowId,
            'flags'            => $result['flags'],
        ];

        $detail->fill($result['totals'] + [
            'status'      => PayrollDetail::STATUS_COMPUTED,
            'salary_type' => $type,
            'snapshot'    => $snapshot,
            'computed_by' => $userId,
            'computed_at' => now(),
        ]);
        $detail->save();

        $detail->items()->delete();
        $detail->items()->createMany(
            array_map(fn (array $line, int $i) => $line + ['sort' => $i + 1], $result['lines'], array_keys($result['lines']))
        );

        return $detail;
    }

    /*
    |--------------------------------------------------------------------------
    | Inputs
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> data shared by every employee of the period */
    private function context(PayrollPeriod $period): array
    {
        $start = $period->period_start->toDateString();
        $end   = $period->period_end->toDateString();

        // Approved overtime this period pays (P3 marked the requests with the period)
        $overtime = OvertimeDetail::query()
            ->without('endorser')
            ->where('payroll_period_id', $period->id)
            ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
            ->get(['id', 'employee_id', 'overtime_date', 'total_hours'])
            ->groupBy('employee_id');

        // Late overtime can be dated before the period, so the schedule is read from the earliest overtime date
        $from = min($start, (string) ($overtime->flatten()->map(fn ($o) => $o->overtime_date->toDateString())->min() ?? $start));

        return [
            'end'             => $end,
            'settings'        => $this->settings->allOn($end),
            'multipliers'     => $this->tables->multipliers($end),
            'earning_types'   => EarningType::query()->get()->keyBy('id'),
            'deduction_types' => DeductionType::query()->get()->keyBy('id'),
            'summaries'       => PayrollAttendanceSummary::query()->where('payroll_period_id', $period->id)->get()->keyBy('employee_id'),
            'adjustments'     => PayrollAdjustment::query()
                ->where('payroll_period_id', $period->id)
                ->where('status', PayrollAdjustment::STATUS_ACTIVE)
                ->get()
                ->groupBy('employee_id'),
            'overtime'        => $overtime,
            'scheduled'       => $overtime->isEmpty() ? [] : $this->scheduledDates($overtime->keys()->all(), $from, $end),
        ];
    }

    /**
     * The dates each employee has a schedule on: employee_id => [Y-m-d => true].
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, array<string, bool>>
     */
    private function scheduledDates(array $employeeIds, string $from, string $to): array
    {
        $map = [];

        EmployeeSchedule::query()
            ->selectRaw('employee_schedule.employee_id, COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) as work_date')
            ->whereIn('employee_schedule.employee_id', $employeeIds)
            ->where(function ($q) {
                $q->whereNull('employee_schedule.schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw('COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?', [$from, $to])
            ->get()
            ->each(function ($row) use (&$map) {
                $map[(int) $row->employee_id][substr((string) $row->work_date, 0, 10)] = true;
            });

        return $map;
    }

    /**
     * Approved overtime minutes of the employee by day type (the names used in the rate table).
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, int>
     */
    private function overtimeByDayType(EmployeeInformation $employee, array $ctx): array
    {
        $minutes = [];

        foreach ($ctx['overtime']->get($employee->id, collect()) as $row) {
            $date    = $row->overtime_date->toDateString();
            $holiday = $this->holidays->on($date, $employee->department_id);
            $rest    = ! isset($ctx['scheduled'][$employee->id][$date]);
            $dayType = $this->dayType($holiday, $rest);

            $minutes[$dayType] = ($minutes[$dayType] ?? 0) + (int) round(((float) $row->total_hours) * 60);
        }

        return $minutes;
    }

    private function dayType(?Holiday $holiday, bool $restDay): string
    {
        $type = $holiday?->type;

        if ($type === Holiday::TYPE_REGULAR) {
            return $restDay ? 'regular_holiday_rest_day' : 'regular_holiday';
        }

        if ($type === Holiday::TYPE_SPECIAL_NON_WORKING || $type === Holiday::TYPE_LOCAL) {
            return $restDay ? 'special_holiday_rest_day' : 'special_holiday';
        }

        if ($restDay) {
            return 'rest_day';
        }

        return $type === Holiday::TYPE_SPECIAL_WORKING ? 'special_working' : 'ordinary';
    }

    /**
     * The salaries in force during the period, for a raise in the middle of it.
     *
     * @return array<int, array{from: string, to: string, salary: string}>
     */
    private function segments(EmployeeInformation $employee, string $start, string $end): array
    {
        $rows = ($employee->relationLoaded('employmentDetails') ? $employee->employmentDetails : $employee->employmentDetails()->get())
            ->filter(fn ($r) => $r->date_effective->toDateString() <= $end && $r->salary_type === 'Monthly')
            ->sortBy(fn ($r) => $r->date_effective->toDateString() . sprintf('%010d', $r->id))
            ->values();

        $segments = [];

        foreach ($rows as $i => $row) {
            $next = $rows->get($i + 1);

            $segments[] = [
                'from'   => max($row->date_effective->toDateString(), $start),
                'to'     => $next ? $next->date_effective->copy()->subDay()->toDateString() : $end,
                'salary' => Money::round($row->basic_salary),
            ];
        }

        return $segments;
    }

    /** @return array<int, array<string, mixed>> */
    private function adjustments(int $employeeId, array $ctx): array
    {
        $out = [];

        foreach ($ctx['adjustments']->get($employeeId, collect()) as $a) {
            $earning = $a->kind === PayrollAdjustment::KIND_EARNING;
            $type    = $earning
                ? $ctx['earning_types']->get($a->earning_type_id)
                : $ctx['deduction_types']->get($a->deduction_type_id);

            $out[] = [
                'id'      => $a->id,
                'kind'    => $earning ? 'earning' : 'deduction',
                'name'    => $type?->name ?? 'Adjustment',
                'taxable' => $earning ? (bool) ($type?->taxable ?? true) : false,
                'amount'  => Money::round($a->amount),
                'reason'  => $a->reason,
            ];
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> the deductions and loans due, first priority first */
    private function loans(int $employeeId, PayrollPeriod $period): array
    {
        $out = [];

        foreach ($this->deductions->dueFor($employeeId, $period) as $d) {
            $has = $d->hasBalance();

            $out[] = [
                'id'             => $d->id,
                'name'           => $d->deduction_type?->name ?? 'Deduction',
                'is_loan'        => (bool) ($d->deduction_type?->is_loan ?? false),
                'has_balance'    => $has,
                'amount'         => DeductionService::nextInstallment(
                    Money::round($d->monthly_amortization),
                    Money::round($d->remaining_balance),
                    $has
                ),
                'balance_before' => Money::round($d->remaining_balance),
                'amortization'   => Money::round($d->monthly_amortization),
                'reference_no'   => $d->reference_no,
            ];
        }

        return $out;
    }

    /*
    |--------------------------------------------------------------------------
    | Period
    |--------------------------------------------------------------------------
    */

    private function assertComputable(PayrollPeriod $period): void
    {
        if (! $period->isComputable()) {
            throw new DomainException(
                "A payroll period that is \"{$period->status}\" cannot be computed. Only Open or Computed periods can."
            );
        }
    }

    /** Period totals: employees that are held are not counted. */
    private function refreshTotals(PayrollPeriod $period): void
    {
        $rows = $period->details()->where('held', false)->get();

        $period->update([
            'total_employees'      => $rows->count(),
            'total_gross'          => Money::sum($rows->pluck('gross_pay')),
            'total_deductions'     => Money::sum($rows->pluck('total_deductions')),
            'total_net'            => Money::sum($rows->pluck('net_pay')),
            'total_employer_share' => Money::sum(
                $rows->flatMap(fn (PayrollDetail $r) => [$r->employer_sss, $r->employer_philhealth, $r->employer_pagibig])
            ),
        ]);
    }
}