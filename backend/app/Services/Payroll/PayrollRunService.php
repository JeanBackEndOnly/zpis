<?php

namespace App\Services\Payroll;

use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PersonName;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Payroll step P6, the Payroll Run workspace: what Payroll sees and does after (and around) the computation.
 *
 *  - overview: totals, one row per employee with exception flags, who could not be computed, comparison with
 *    the previous run, and the progress of a background computation
 *  - breakdown: every line of one employee's result
 *  - hold / lift the hold of an employee (reason required)
 *  - submit the computed run to Admin (period becomes "Under Review")
 *  - history of runs
 *
 * Exception flags (per employee):
 *   negative_net   net pay is zero or less because deductions did not fit
 *   zero_hours     no hours worked and no paid leave in the period
 *   large_change   gross pay moved 20% or more from the previous period
 *   missing_ids    SSS, PhilHealth, Pag-IBIG or TIN number missing where it applies
 *   + the flags the calculator wrote into the snapshot (prorated, no tax bracket, ...)
 */
class PayrollRunService
{
    /** Gross pay that moves by this share (0.20 = 20%) or more from the previous period is flagged. */
    public const LARGE_CHANGE = 0.20;

    private const CALC_ERRORS = ['no_contribution_row', 'no_tax_bracket', 'missing_multiplier'];
    private const CALC_INFO   = ['commission_no_fixed_pay', 'prorated'];
    private const CALC_SKIP   = ['zero_pay']; // already covered by zero_hours

    public function __construct(private readonly AttendanceProcessor $attendance)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | Exception flags (pure, tested without a database)
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $f  net_pay, carried_over, gross_pay, previous_gross, salary_type,
     *                                   present_days, paid_leave_days, missing_ids (list), calc_flags (list)
     * @return array<int, array{code: string, severity: string, message: string}>
     */
    public static function exceptionFlags(array $f): array
    {
        $flags   = [];
        $net     = Money::round($f['net_pay'] ?? 0);
        $carried = Money::round($f['carried_over'] ?? 0);
        $gross   = Money::round($f['gross_pay'] ?? 0);

        if (Money::isNegative($net) || (Money::isZero($net) && ! Money::isZero($carried))) {
            $flags[] = self::flag('negative_net', 'error',
                'Net pay is ' . Money::format($net) . ': deductions of ' . Money::format($carried) . ' did not fit and are carried over.');
        }

        if (($f['salary_type'] ?? '') !== 'Commission'
            && (int) ($f['present_days'] ?? 0) === 0
            && (int) ($f['paid_leave_days'] ?? 0) === 0) {
            $flags[] = self::flag('zero_hours', 'warning', 'No hours worked and no paid leave in this period.');
        }

        $previous = $f['previous_gross'] ?? null;

        if ($previous !== null && Money::cents($previous) > 0) {
            $ratio = (Money::cents($gross) - Money::cents($previous)) / Money::cents($previous);

            if (abs($ratio) >= self::LARGE_CHANGE) {
                $flags[] = self::flag('large_change', 'warning', sprintf(
                    'Gross pay changed by %s%.1f%% from the previous period (%s to %s).',
                    $ratio > 0 ? '+' : '-',
                    abs($ratio) * 100,
                    Money::format($previous),
                    Money::format($gross),
                ));
            }
        }

        if (! empty($f['missing_ids'])) {
            $flags[] = self::flag('missing_ids', 'error', 'Missing number: ' . implode(', ', $f['missing_ids']) . '.');
        }

        foreach ($f['calc_flags'] ?? [] as $c) {
            $code = (string) ($c['code'] ?? '');

            if ($code === '' || in_array($code, self::CALC_SKIP, true)) {
                continue;
            }

            $severity = in_array($code, self::CALC_ERRORS, true) ? 'error'
                : (in_array($code, self::CALC_INFO, true) ? 'info' : 'warning');

            $flags[] = self::flag($code, $severity, (string) ($c['message'] ?? $code));
        }

        return $flags;
    }

    /** @return array{code: string, severity: string, message: string} */
    private static function flag(string $code, string $severity, string $message): array
    {
        return ['code' => $code, 'severity' => $severity, 'message' => $message];
    }

    /*
    |--------------------------------------------------------------------------
    | Overview
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $filters  department_id, unit_section_id, employee, employee_id,
     *                                         status (held|active), flagged, page, per_page
     * @return array<string, mixed>
     */
    public function overview(PayrollPeriod $period, array $filters, ?User $user): array
    {
        $previousPeriod = $this->previousPeriod($period);
        $previous       = $this->previousDetails($previousPeriod);
        $all            = $this->rows($period, $filters, $previous);

        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($filters['per_page'] ?? 50)));

        $active = $all->where('held', false);

        return [
            'period'       => $this->periodInfo($period, $user),
            'progress'     => PayrollRunProgress::get($period->id),
            'summary'      => [
                'computed'     => $all->count(),
                'held'         => $all->where('held', true)->count(),
                'with_flags'   => $all->filter(fn ($r) => $r['flag_count'] > 0)->count(),
                'with_errors'  => $all->where('has_errors', true)->count(),
            ],
            'totals'       => $this->totalsOf($active),
            'comparison'   => $this->comparison($this->totalsOf($active), $previousPeriod),
            'rows'         => [
                'data'     => $all->forPage($page, $perPage)->values(),
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $all->count(),
            ],
            'not_computed' => $this->notComputed($period, $filters),
        ];
    }

    /** @return array<string, mixed> */
    public function periodInfo(PayrollPeriod $period, ?User $user): array
    {
        return [
            'id'              => $period->id,
            'period_start'    => $period->period_start->toDateString(),
            'period_end'      => $period->period_end->toDateString(),
            'pay_date'        => $period->pay_date?->toDateString(),
            'period_type'     => $period->period_type,
            'status'          => $period->status,
            'submitted_at'    => $period->submitted_at?->toIso8601String(),
            'rejection_remark' => $period->rejection_remark,
            'can_compute'     => $period->isComputable() && $user?->can('compute', $period) === true,
            'can_submit'      => $period->status === PayrollPeriod::STATUS_COMPUTED && $user?->can('submit', $period) === true,
        ];
    }

    /**
     * One row per computed employee, with the exception flags.
     *
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, PayrollDetail>|null  $previous  previous period's details by employee
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(PayrollPeriod $period, array $filters = [], ?Collection $previous = null): Collection
    {
        $previous ??= $this->previousDetails($this->previousPeriod($period));

        $query = PayrollDetail::query()
            ->where('payroll_period_id', $period->id)
            ->with(['employee' => fn ($q) => $q->withTrashed()->with([
                'user:id,first_name,middle_name,last_name,suffix',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'payProfile',
            ])]);

        if (! empty($filters['department_id'])) {
            $query->whereHas('employee', fn ($q) => $q->withTrashed()->where('department_id', (int) $filters['department_id']));
        }

        if (! empty($filters['unit_section_id'])) {
            $query->whereHas('employee', fn ($q) => $q->withTrashed()->where('unit_section_id', (int) $filters['unit_section_id']));
        }

        if (! empty($filters['employee_id'])) {
            $query->where('employee_id', (int) $filters['employee_id']);
        }

        if (! empty($filters['employee'])) {
            $term = '%' . trim((string) $filters['employee']) . '%';

            $query->whereHas('employee', fn ($q) => $q->withTrashed()->where(function ($w) use ($term) {
                $w->where('employment_id', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term));
            }));
        }

        if (($filters['status'] ?? null) === 'held') {
            $query->where('held', true);
        } elseif (($filters['status'] ?? null) === 'active') {
            $query->where('held', false);
        }

        $rows = $query->get()
            ->map(fn (PayrollDetail $d) => $this->row($d, $previous->get($d->employee_id)))
            ->sortBy('full_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        if (! empty($filters['flagged'])) {
            $rows = $rows->filter(fn ($r) => $r['flag_count'] > 0)->values();
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(PayrollDetail $d, ?PayrollDetail $previous): array
    {
        $e        = $d->employee;
        $snapshot = $d->snapshot ?? [];
        $att      = $snapshot['attendance'] ?? [];

        $flags = self::exceptionFlags([
            'net_pay'         => $d->net_pay,
            'carried_over'    => $d->carried_over_deduction,
            'gross_pay'       => $d->gross_pay,
            'previous_gross'  => $previous?->gross_pay,
            'salary_type'     => $d->salary_type,
            'present_days'    => $att['present_days'] ?? 0,
            'paid_leave_days' => $att['paid_leave_days'] ?? 0,
            'missing_ids'     => $e ? $this->missingIds($e) : [],
            'calc_flags'      => $snapshot['flags'] ?? [],
        ]);

        $changePct = $previous && Money::cents($previous->gross_pay) > 0
            ? round((Money::cents($d->gross_pay) - Money::cents($previous->gross_pay)) / Money::cents($previous->gross_pay) * 100, 1)
            : null;

        return [
            'id'                     => $d->id,
            'employee_id'            => $d->employee_id,
            'employment_id'          => $e?->employment_id,
            'full_name'              => PersonName::employee($e),
            'department'             => $e?->department?->department_name,
            'unit_section'           => $e?->unit_section?->unit_section_name,
            'salary_type'            => $d->salary_type,
            'status'                 => $d->status,
            'held'                   => (bool) $d->held,
            'hold_reason'            => $d->hold_reason,
            'basic_pay'              => (string) $d->basic_pay,
            'overtime_pay'           => (string) $d->overtime_pay,
            'gross_pay'              => (string) $d->gross_pay,
            'total_deductions'       => (string) $d->total_deductions,
            'net_pay'                => (string) $d->net_pay,
            'carried_over_deduction' => (string) $d->carried_over_deduction,
            'previous_gross'         => $previous ? (string) $previous->gross_pay : null,
            'previous_net'           => $previous ? (string) $previous->net_pay : null,
            'change_pct'             => $changePct,
            'computed_at'            => $d->computed_at?->toIso8601String(),
            'flags'                  => $flags,
            'flag_count'             => count(array_filter($flags, fn ($f) => $f['severity'] !== 'info')),
            'has_errors'             => count(array_filter($flags, fn ($f) => $f['severity'] === 'error')) > 0,
        ];
    }

    /** @return array<int, string> the ID numbers that apply to the employee but are empty */
    private function missingIds(EmployeeInformation $e): array
    {
        $p       = $e->payProfile;
        $missing = [];

        if (($p?->sss_applicable ?? true) && trim((string) $e->sss_no) === '') {
            $missing[] = 'SSS';
        }

        if (($p?->philhealth_applicable ?? true) && trim((string) $e->philhealth_no) === '') {
            $missing[] = 'PhilHealth';
        }

        if (($p?->pagibig_applicable ?? true) && trim((string) $e->pagibig_no) === '') {
            $missing[] = 'Pag-IBIG';
        }

        if (($p?->tax_setting ?? EmployeePayProfile::TAX_WITHHOLDING) !== EmployeePayProfile::TAX_EXEMPT
            && trim((string) $e->tin_no) === '') {
            $missing[] = 'TIN';
        }

        return $missing;
    }

    /**
     * Employees paid in the period that have no result, and why.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function notComputed(PayrollPeriod $period, array $filters): array
    {
        $done      = PayrollDetail::query()->where('payroll_period_id', $period->id)->pluck('employee_id')->all();
        $summaries = PayrollAttendanceSummary::query()->where('payroll_period_id', $period->id)->pluck('employee_id')->all();
        $end       = $period->period_end->toDateString();

        return $this->attendance->employees($period)
            ->reject(fn (EmployeeInformation $e) => in_array($e->id, $done, true))
            ->when(! empty($filters['department_id']), fn ($c) => $c->where('department_id', (int) $filters['department_id']))
            ->when(! empty($filters['unit_section_id']), fn ($c) => $c->where('unit_section_id', (int) $filters['unit_section_id']))
            ->map(function (EmployeeInformation $e) use ($summaries, $end) {
                $hasSalary = $e->employmentDetails->contains(fn ($r) => $r->date_effective->toDateString() <= $end);

                $reason = ! in_array($e->id, $summaries, true)
                    ? 'Attendance has not been processed for this employee.'
                    : (! $hasSalary ? 'No salary on file for this period.' : 'Not computed yet.');

                return [
                    'employee_id'   => $e->id,
                    'employment_id' => $e->employment_id,
                    'full_name'     => PersonName::employee($e),
                    'reason'        => $reason,
                ];
            })
            ->sortBy('full_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Totals and comparison with the previous run
    |--------------------------------------------------------------------------
    */

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, string|int>
     */
    private function totalsOf(Collection $rows): array
    {
        return [
            'employees'  => $rows->count(),
            'gross'      => Money::sum($rows->pluck('gross_pay')),
            'deductions' => Money::sum($rows->pluck('total_deductions')),
            'net'        => Money::sum($rows->pluck('net_pay')),
        ];
    }

    /**
     * @param  array<string, string|int>  $current
     * @return array<string, mixed>|null
     */
    private function comparison(array $current, ?PayrollPeriod $previous): ?array
    {
        if (! $previous) {
            return null;
        }

        $rows = PayrollDetail::query()->where('payroll_period_id', $previous->id)->where('held', false)
            ->get(['gross_pay', 'total_deductions', 'net_pay']);

        $before = [
            'employees'  => $rows->count(),
            'gross'      => Money::sum($rows->pluck('gross_pay')),
            'deductions' => Money::sum($rows->pluck('total_deductions')),
            'net'        => Money::sum($rows->pluck('net_pay')),
        ];

        $diff = [];

        foreach (['gross', 'deductions', 'net'] as $key) {
            $diff[$key] = [
                'amount'  => Money::sub($current[$key], $before[$key]),
                'percent' => Money::cents($before[$key]) > 0
                    ? round((Money::cents($current[$key]) - Money::cents($before[$key])) / Money::cents($before[$key]) * 100, 1)
                    : null,
            ];
        }

        return [
            'previous_period' => [
                'id'           => $previous->id,
                'period_start' => $previous->period_start->toDateString(),
                'period_end'   => $previous->period_end->toDateString(),
                'status'       => $previous->status,
            ],
            'previous'        => $before,
            'difference'      => $diff + ['employees' => (int) $current['employees'] - $before['employees']],
        ];
    }

    private function previousPeriod(PayrollPeriod $period): ?PayrollPeriod
    {
        return PayrollPeriod::query()
            ->whereDate('period_end', '<', $period->period_start->toDateString())
            ->where('status', '!=', PayrollPeriod::STATUS_DRAFT)
            ->whereHas('details')
            ->orderByDesc('period_end')
            ->first();
    }

    /** @return Collection<int, PayrollDetail> */
    private function previousDetails(?PayrollPeriod $previous): Collection
    {
        return $previous
            ? PayrollDetail::query()->where('payroll_period_id', $previous->id)->get(['employee_id', 'gross_pay', 'net_pay'])->keyBy('employee_id')
            : collect();
    }

    /*
    |--------------------------------------------------------------------------
    | One employee
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    public function breakdown(PayrollDetail $detail): array
    {
        $detail->load([
            'period',
            'items',
            'employee' => fn ($q) => $q->withTrashed()->with([
                'user:id,first_name,middle_name,last_name,suffix',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
                'payProfile',
            ]),
        ]);

        $previous = $this->previousDetails($this->previousPeriod($detail->period))->get($detail->employee_id);
        $row      = $this->row($detail, $previous);

        $line = fn ($i) => [
            'id'          => $i->id,
            'line_type'   => $i->line_type,
            'code'        => $i->code,
            'description' => $i->description,
            'quantity'    => $i->quantity === null ? null : (string) $i->quantity,
            'rate'        => $i->rate === null ? null : (string) $i->rate,
            'amount'      => (string) $i->amount,
            'taxable'     => (bool) $i->taxable,
            'meta'        => $i->meta,
        ];

        $snapshot = $detail->snapshot ?? [];

        return [
            'summary'     => $row,
            'position'    => $detail->employee?->position?->position_title,
            'earnings'    => $detail->items->where('direction', 'earning')->map($line)->values(),
            'deductions'  => $detail->items->where('direction', 'deduction')->map($line)->values(),
            'employer'    => $detail->items->where('direction', 'employer')->map($line)->values(),
            'totals'      => [
                'total_earnings'   => (string) $detail->total_earnings,
                'total_deductions' => (string) $detail->total_deductions,
                'net_pay'          => (string) $detail->net_pay,
                'carried_over'     => (string) $detail->carried_over_deduction,
            ],
            'used'        => [
                'rates'            => $snapshot['rates'] ?? null,
                'salary'           => $snapshot['salary'] ?? null,
                'attendance'       => $snapshot['attendance'] ?? null,
                'overtime_minutes' => $snapshot['overtime_minutes'] ?? null,
                'settings'         => $snapshot['settings'] ?? null,
            ],
            'period'      => [
                'id'           => $detail->period->id,
                'period_start' => $detail->period->period_start->toDateString(),
                'period_end'   => $detail->period->period_end->toDateString(),
                'status'       => $detail->period->status,
            ],
        ];
    }

    /**
     * Hold an employee out of the run (reason required) or lift the hold.
     * Held employees keep their result but are not counted in the totals and are not released.
     *
     * @throws DomainException
     */
    public function hold(Request $request, PayrollDetail $detail, bool $held, ?string $reason): PayrollDetail
    {
        $period = $detail->period;

        if (! $period->isComputable()) {
            throw new DomainException('A hold can only be changed while the period is Open or Computed.');
        }

        $reason = $held ? trim((string) $reason) : null;

        if ($held && $reason === '') {
            throw new DomainException('A reason is required to hold an employee.');
        }

        return DB::transaction(function () use ($request, $detail, $period, $held, $reason) {
            $old = ['held' => (bool) $detail->held, 'hold_reason' => $detail->hold_reason];

            $detail->update(['held' => $held, 'hold_reason' => $reason]);

            $this->refreshTotals($period);

            PayrollAudit::record(
                $request,
                $held ? PayrollAudit::HELD : PayrollAudit::UNHELD,
                $detail,
                $old,
                ['held' => $held, 'hold_reason' => $reason, 'employee_id' => $detail->employee_id],
                $held ? $reason : $old['hold_reason'],
            );

            return $detail;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Submit and history
    |--------------------------------------------------------------------------
    */

    /**
     * Send the computed run to Admin. The period becomes "Under Review".
     * Not allowed while attendance, leave or overtime problems that block payroll are still open.
     *
     * @throws DomainException
     */
    public function submit(Request $request, PayrollPeriod $period, ?string $note): PayrollPeriod
    {
        if ($period->status !== PayrollPeriod::STATUS_COMPUTED) {
            throw new DomainException('Only a computed period can be submitted for approval.');
        }

        $included = PayrollDetail::query()->where('payroll_period_id', $period->id)->where('held', false)->count();

        if ($included === 0) {
            throw new DomainException('There is nobody to pay: every result is on hold or nothing was computed.');
        }

        $readiness = $this->attendance->readiness($period);

        if ($readiness['blocking'] > 0) {
            throw new DomainException(
                $readiness['blocking'] . ' problem' . ($readiness['blocking'] === 1 ? '' : 's')
                . ' still block payroll (attendance, leave or overtime). Resolve them and recompute first.'
            );
        }

        return DB::transaction(function () use ($request, $period, $note) {
            $this->refreshTotals($period);

            $period->transitionTo(PayrollPeriod::STATUS_UNDER_REVIEW, [
                'submitted_by'     => $request->user()?->id,
                'submitted_at'     => now(),
                'rejection_remark' => null,
            ]);

            PayrollAudit::record(
                $request,
                PayrollAudit::SUBMITTED,
                $period,
                ['status' => PayrollPeriod::STATUS_COMPUTED],
                [
                    'status'    => PayrollPeriod::STATUS_UNDER_REVIEW,
                    'employees' => $period->total_employees,
                    'gross'     => (string) $period->total_gross,
                    'net'       => (string) $period->total_net,
                ],
                $note,
            );

            return $period;
        });
    }

    /**
     * The runs so far, newest first.
     *
     * @return array<string, mixed>
     */
    public function history(int $page = 1, int $perPage = 20): array
    {
        $paginator = PayrollPeriod::query()
            ->where('status', '!=', PayrollPeriod::STATUS_DRAFT)
            ->with(['submitter:id,first_name,middle_name,last_name,suffix', 'approver:id,first_name,middle_name,last_name,suffix', 'releaser:id,first_name,middle_name,last_name,suffix'])
            ->orderByDesc('period_start')
            ->paginate(min(100, max(1, $perPage)), ['*'], 'page', max(1, $page));

        return [
            'data' => $paginator->getCollection()->map(fn (PayrollPeriod $p) => [
                'id'              => $p->id,
                'period_start'    => $p->period_start->toDateString(),
                'period_end'      => $p->period_end->toDateString(),
                'pay_date'        => $p->pay_date?->toDateString(),
                'status'          => $p->status,
                'total_employees' => $p->total_employees,
                'total_gross'     => (string) $p->total_gross,
                'total_deductions' => (string) $p->total_deductions,
                'total_net'       => (string) $p->total_net,
                'submitted_by'    => $p->submitter ? PersonName::user($p->submitter) : null,
                'submitted_at'    => $p->submitted_at?->toIso8601String(),
                'approved_by'     => $p->approver ? PersonName::user($p->approver) : null,
                'approved_at'     => $p->approved_at?->toIso8601String(),
                'released_by'     => $p->releaser ? PersonName::user($p->releaser) : null,
                'released_at'     => $p->released_at?->toIso8601String(),
            ])->values(),
            'page'     => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total'    => $paginator->total(),
        ];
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