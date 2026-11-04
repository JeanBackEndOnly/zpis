<?php

namespace App\Services\Payroll;

use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\PayrollDetail;
use App\Models\PayrollDetailItem;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\UnitSection;
use App\Support\Payroll\Money;
use App\Support\Payroll\PersonName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Payroll step P10: the payroll reports.
 *
 * Every report reads the SAVED results (payroll_details and payroll_detail_items) of periods that are
 * Approved, Released or Closed. Nothing is recomputed, so a report never changes when a rate, a table
 * or attendance changes later. A held employee is left out, the same as on the payslip list.
 *
 * Every report comes back in the same shape, so one screen and one exporter (PDF, Excel, CSV) serve all:
 *   report, title, subtitle, columns[{key,label,type,sum}], rows[], totals{}, summary[]|null, reconciliation|null
 * Column types: text, money (2 decimals), number (whole), hours (2 decimals), decimal (2 decimals, never summed).
 *
 * Reports: register, contributions, deductions, overtime, attendance-deductions, release-list, history.
 * The register also carries the reconciliation: the payslip totals must equal the register totals.
 */
class PayrollReportService
{
    /** key => [title, description] */
    public const REPORTS = [
        'register'              => ['Payroll Register', 'Every employee\'s earnings, deductions and net pay for a period, by employee, department or unit / section.'],
        'contributions'         => ['Contribution Report', 'SSS, PhilHealth, Pag-IBIG and withholding tax with the employee and employer share.'],
        'deductions'            => ['Deductions Report', 'Loans and other deductions taken in a period with the balance before and after.'],
        'overtime'              => ['Overtime Pay Report', 'Overtime pay by employee and day type, from approved overtime only.'],
        'attendance-deductions' => ['Attendance Deductions Report', 'Absences, unpaid leave, late and undertime taken from pay.'],
        'release-list'          => ['Release List', 'Who gets paid, how (cash or bank) and how much.'],
        'history'               => ['Payroll History', 'One employee\'s pay for every approved or released period.'],
    ];

    private const AGENCIES = [
        'sss'        => ['label' => 'SSS', 'employee' => 'sss', 'employer' => 'employer_sss', 'id' => 'sss_no', 'id_label' => 'SSS no.'],
        'philhealth' => ['label' => 'PhilHealth', 'employee' => 'philhealth', 'employer' => 'employer_philhealth', 'id' => 'philhealth_no', 'id_label' => 'PhilHealth no.'],
        'pagibig'    => ['label' => 'Pag-IBIG', 'employee' => 'pagibig', 'employer' => 'employer_pagibig', 'id' => 'pagibig_no', 'id_label' => 'Pag-IBIG no.'],
        'tax'        => ['label' => 'Withholding tax', 'employee' => 'tax_deduction', 'employer' => null, 'id' => 'tin_no', 'id_label' => 'TIN'],
    ];

    /** Codes of attendance deductions that take days (the others take hours). */
    private const DAY_CODES = ['absence', 'unpaid_leave'];

    /** @return array<int, string> the keys, for the route pattern */
    public static function keys(): array
    {
        return array_keys(self::REPORTS);
    }

    /*
    |--------------------------------------------------------------------------
    | Filters for the screen
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    public function options(): array
    {
        $periods = PayrollPeriod::query()
            ->whereIn('status', PayrollPeriod::LOCKED_STATUSES)
            ->orderByDesc('period_end')
            ->get(['id', 'period_start', 'period_end', 'pay_date', 'status'])
            ->map(fn (PayrollPeriod $p) => [
                'id'           => $p->id,
                'period_start' => $p->period_start->toDateString(),
                'period_end'   => $p->period_end->toDateString(),
                'pay_date'     => $p->pay_date?->toDateString(),
                'status'       => $p->status,
            ])->values()->all();

        $departments = Department::query()->orderBy('department_name')->get(['id', 'department_name'])
            ->map(fn (Department $d) => ['id' => $d->id, 'department_name' => $d->department_name])
            ->values()->all();

        $units = UnitSection::query()->orderBy('unit_section_name')->get(['id', 'department_id', 'unit_section_name'])
            ->map(fn (UnitSection $u) => [
                'id'                => $u->id,
                'department_id'     => $u->department_id,
                'unit_section_name' => $u->unit_section_name,
            ])->values()->all();

        $reports = collect(self::REPORTS)
            ->map(fn (array $r, string $key) => ['key' => $key, 'title' => $r[0], 'description' => $r[1]])
            ->values()->all();

        return [
            'reports'      => $reports,
            'periods'      => $periods,
            'departments'  => $departments,
            'unit_sections' => $units,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Build a report
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $f  validated filters (period_id, department_id, unit_section_id, employee_id,
     *                                   group_by, agency, payment_method, year)
     * @return array<string, mixed>
     */
    public function build(string $report, array $f): array
    {
        if (! isset(self::REPORTS[$report])) {
            throw new InvalidArgumentException("\"{$report}\" is not a payroll report.");
        }

        $data = match ($report) {
            'register'              => $this->register($f),
            'contributions'         => $this->contributions($f),
            'deductions'            => $this->deductions($f),
            'overtime'              => $this->overtime($f),
            'attendance-deductions' => $this->attendanceDeductions($f),
            'release-list'          => $this->releaseList($f),
            'history'               => $this->history($f),
        };

        return [
            'report'         => $report,
            'title'          => self::REPORTS[$report][0],
            'subtitle'       => $this->subtitle($report, $f),
            'columns'        => $data['columns'],
            'rows'           => $data['rows'],
            'totals'         => $data['totals'],
            'summary'        => $data['summary'] ?? null,
            'reconciliation' => $data['reconciliation'] ?? null,
            'generated_at'   => now()->toIso8601String(),
        ];
    }

    /** The record an export is logged against: the period, or the employee for the history report. */
    public function subject(string $report, array $f): Model
    {
        if ($report === 'history') {
            return EmployeeInformation::query()->withTrashed()->findOrFail($f['employee_id']);
        }

        return PayrollPeriod::query()->findOrFail($f['period_id']);
    }

    /** A safe file name, for example payroll-register-2026-06-01_to_2026-06-15.pdf */
    public function fileName(array $report, array $f, string $format): string
    {
        $parts = [Str::slug($report['title'])];

        if (! empty($f['period_id']) && ($p = PayrollPeriod::query()->find($f['period_id']))) {
            $parts[] = $p->period_start->toDateString() . '_to_' . $p->period_end->toDateString();
        }

        if (! empty($f['employee_id'])) {
            $parts[] = 'employee-' . (int) $f['employee_id'];
        }

        if (! empty($f['year'])) {
            $parts[] = (int) $f['year'];
        }

        if (($report['report'] ?? '') === 'contributions') {
            $parts[] = $f['agency'] ?? 'sss';
        }

        return implode('-', $parts) . '.' . $format;
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Payroll register
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function register(array $f): array
    {
        $groupBy = $f['group_by'] ?? 'employee';
        $details = $this->ordered($this->details($f)->get());

        $money = [
            ['basic_pay', 'Basic pay'], ['overtime_pay', 'Overtime'], ['other_earnings', 'Other earnings'],
            ['gross_pay', 'Gross pay'], ['sss', 'SSS'], ['philhealth', 'PhilHealth'], ['pagibig', 'Pag-IBIG'],
            ['tax', 'Tax'], ['other_deductions', 'Other deductions'], ['total_deductions', 'Total deductions'],
            ['net_pay', 'Net pay'], ['employer_share', 'Employer share'],
        ];

        $moneyColumns = array_map(fn (array $m) => $this->col($m[0], $m[1], 'money'), $money);

        $rows = $details->map(fn (PayrollDetail $d) => $this->person($d) + [
            'basic_pay'        => Money::round($d->basic_pay),
            'overtime_pay'     => Money::round($d->overtime_pay),
            'other_earnings'   => Money::sub($d->gross_pay, Money::add($d->basic_pay, $d->overtime_pay)),
            'gross_pay'        => Money::round($d->gross_pay),
            'sss'              => Money::round($d->sss),
            'philhealth'       => Money::round($d->philhealth),
            'pagibig'          => Money::round($d->pagibig),
            'tax'              => Money::round($d->tax_deduction),
            'other_deductions' => Money::sub(
                $d->total_deductions,
                Money::add($d->sss, $d->philhealth, $d->pagibig, $d->tax_deduction)
            ),
            'total_deductions' => Money::round($d->total_deductions),
            'net_pay'          => Money::round($d->net_pay),
            'employer_share'   => Money::add($d->employer_sss, $d->employer_philhealth, $d->employer_pagibig),
        ]);

        if ($groupBy === 'employee') {
            $columns = array_merge($this->personColumns(), $moneyColumns);
        } else {
            $field = $groupBy === 'department' ? 'department' : 'unit_section';

            $rows = $rows
                ->groupBy(fn (array $r) => (string) ($r[$field] ?? '(none)'))
                ->map(function (Collection $group, $name) use ($field, $money) {
                    $row = [$field => (string) $name, 'employees' => $group->count()];

                    foreach ($money as [$key]) {
                        $row[$key] = Money::sum($group->pluck($key));
                    }

                    return $row;
                })
                ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            $columns = array_merge(
                [$this->col($field, $groupBy === 'department' ? 'Department' : 'Unit / section', 'text', false), $this->col('employees', 'Employees', 'number')],
                $moneyColumns
            );
        }

        return [
            'columns'        => $columns,
            'rows'           => $rows->all(),
            'totals'         => $this->totals($columns, $rows),
            'reconciliation' => $this->reconcile($details),
        ];
    }

    /**
     * Payslip totals must equal the register totals. Compared per employee on gross pay, total deductions
     * and net pay. An employee with no payslip yet is counted as missing (not as a difference).
     *
     * @param  Collection<int, PayrollDetail>  $details
     * @return array<string, mixed>|null
     */
    private function reconcile(Collection $details): ?array
    {
        if ($details->isEmpty()) {
            return null;
        }

        $slips = Payslip::query()
            ->whereIn('payroll_detail_id', $details->pluck('id'))
            ->get(['id', 'payroll_detail_id', 'data'])
            ->keyBy('payroll_detail_id');

        $register = ['gross' => '0.00', 'deductions' => '0.00', 'net' => '0.00'];
        $payslips = $register;
        $compared = 0;
        $missing = 0;
        $mismatches = [];

        foreach ($details as $d) {
            $slip = $slips->get($d->id);

            if ($slip === null) {
                $missing++;

                continue;
            }

            $t = (($slip->data ?? [])['totals'] ?? []);
            $compared++;

            $pairs = [
                'gross'      => [$d->gross_pay, $t['gross'] ?? null],
                'deductions' => [$d->total_deductions, $t['total_deductions'] ?? null],
                'net'        => [$d->net_pay, $t['net'] ?? null],
            ];

            foreach ($pairs as $field => [$fromRegister, $fromPayslip]) {
                $register[$field] = Money::add($register[$field], $fromRegister);
                $payslips[$field] = Money::add($payslips[$field], $fromPayslip);

                if (! Money::equals($fromRegister, $fromPayslip)) {
                    $mismatches[] = [
                        'employment_id' => $d->employee?->employment_id,
                        'name'          => PersonName::employee($d->employee),
                        'field'         => $field,
                        'register'      => Money::round($fromRegister),
                        'payslip'       => Money::round($fromPayslip),
                    ];
                }
            }
        }

        return [
            'employees'        => $details->count(),
            'compared'         => $compared,
            'missing_payslips' => $missing,
            'mismatch_count'   => count($mismatches),
            'register'         => $register,
            'payslips'         => $payslips,
            'mismatches'       => array_slice($mismatches, 0, 25),
            'matches'          => $missing === 0 && $mismatches === [],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Contributions
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function contributions(array $f): array
    {
        $a       = self::AGENCIES[$f['agency'] ?? 'sss'];
        $details = $this->ordered($this->details($f)->get());

        $rows = $details->map(function (PayrollDetail $d) use ($a) {
            $employee = Money::round($d->{$a['employee']});
            $employer = $a['employer'] === null ? null : Money::round($d->{$a['employer']});

            return $this->person($d) + [
                'id_no'          => $d->employee?->{$a['id']},
                'gross_pay'      => Money::round($d->gross_pay),
                'employee_share' => $employee,
                'employer_share' => $employer,
                'total'          => $employer === null ? $employee : Money::add($employee, $employer),
            ];
        })->filter(fn (array $r) => ! Money::isZero($r['employee_share'])
            || ($r['employer_share'] !== null && ! Money::isZero($r['employer_share'])))->values();

        $columns = array_merge($this->personColumns(), [$this->col('id_no', $a['id_label'], 'text', false)]);

        if ($a['employer'] === null) {
            $columns[] = $this->col('gross_pay', 'Gross pay', 'money');
            $columns[] = $this->col('employee_share', 'Tax withheld', 'money');
        } else {
            $columns[] = $this->col('employee_share', 'Employee share', 'money');
            $columns[] = $this->col('employer_share', 'Employer share', 'money');
            $columns[] = $this->col('total', 'Total remittance', 'money');
        }

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $this->totals($columns, $rows)];
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Deductions (loans and others, with balances)
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function deductions(array $f): array
    {
        $details = $this->ordered($this->details($f)->get());

        $items = $this->items($details, fn ($q) => $q
            ->where('direction', PayrollDetailItem::DIR_DEDUCTION)
            ->where(fn ($w) => $w
                ->where('code', 'like', 'deduction_%')
                ->orWhere('line_type', PayrollDetailItem::TYPE_ADJUSTMENT)));

        $rows = $this->itemRows($details, $items, function (PayrollDetailItem $i) {
            $m = $i->meta ?? [];

            return [
                'description'       => $i->description,
                'reference_no'      => $m['reference_no'] ?? null,
                'due'               => Money::round($m['due'] ?? $i->amount),
                'deducted'          => Money::round($i->amount),
                'unpaid'            => Money::round($m['unpaid'] ?? 0),
                'balance_before'    => isset($m['balance_before']) ? Money::round($m['balance_before']) : null,
                'balance_after'     => isset($m['balance_after']) ? Money::round($m['balance_after']) : null,
                'installments_left' => $m['installments_left'] ?? null,
            ];
        });

        $columns = array_merge($this->personColumns(), [
            $this->col('description', 'Deduction', 'text', false),
            $this->col('reference_no', 'Reference no.', 'text', false),
            $this->col('due', 'Due', 'money'),
            $this->col('deducted', 'Deducted', 'money'),
            $this->col('unpaid', 'Carried over', 'money'),
            $this->col('balance_before', 'Balance before', 'money'),
            $this->col('balance_after', 'Balance after', 'money'),
            $this->col('installments_left', 'Installments left', 'number', false),
        ]);

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $this->totals($columns, $rows)];
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Overtime pay
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function overtime(array $f): array
    {
        $details = $this->ordered($this->details($f)->get());

        $items = $this->items($details, fn ($q) => $q
            ->where('direction', PayrollDetailItem::DIR_EARNING)
            ->where('line_type', PayrollDetailItem::TYPE_OVERTIME));

        $rows = $this->itemRows($details, $items, fn (PayrollDetailItem $i) => [
            'description' => $i->description,
            'hours'       => $i->quantity === null ? null : (float) $i->quantity,
            'rate'        => $i->rate === null ? null : Money::round($i->rate),
            'multiplier'  => $i->meta['multiplier'] ?? null,
            'amount'      => Money::round($i->amount),
        ]);

        $columns = array_merge($this->personColumns(), [
            $this->col('description', 'Day type', 'text', false),
            $this->col('hours', 'Hours', 'hours'),
            $this->col('rate', 'Hourly rate', 'money', false),
            $this->col('multiplier', 'Multiplier', 'decimal', false),
            $this->col('amount', 'Overtime pay', 'money'),
        ]);

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $this->totals($columns, $rows)];
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Attendance deductions
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function attendanceDeductions(array $f): array
    {
        $details = $this->ordered($this->details($f)->get());

        $items = $this->items($details, fn ($q) => $q
            ->where('direction', PayrollDetailItem::DIR_DEDUCTION)
            ->where('line_type', PayrollDetailItem::TYPE_DEDUCTION)
            ->where('code', 'not like', 'deduction_%'));

        $rows = $this->itemRows($details, $items, function (PayrollDetailItem $i) {
            $qty = $i->quantity === null ? null : rtrim(rtrim((string) $i->quantity, '0'), '.');
            $unit = in_array($i->code, self::DAY_CODES, true) ? 'day' : 'hr';

            return [
                'description' => $i->description,
                'quantity'    => $qty === null ? null : $qty . ' ' . $unit . ($qty === '1' ? '' : 's'),
                'rate'        => $i->rate === null ? null : Money::round($i->rate),
                'amount'      => Money::round($i->amount),
            ];
        });

        $columns = array_merge($this->personColumns(), [
            $this->col('description', 'Deduction', 'text', false),
            $this->col('quantity', 'Quantity', 'text', false),
            $this->col('rate', 'Rate', 'money', false),
            $this->col('amount', 'Amount', 'money'),
        ]);

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $this->totals($columns, $rows)];
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Release list (cash or bank)
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function releaseList(array $f): array
    {
        $method = $f['payment_method'] ?? null;
        $of     = fn (PayrollDetail $d) => $d->employee?->payProfile?->payment_method ?? EmployeePayProfile::METHOD_CASH;

        // Nothing to release when net pay is zero
        $details = $this->ordered($this->details($f)->get())
            ->filter(fn (PayrollDetail $d) => ! Money::isZero($d->net_pay))
            ->filter(fn (PayrollDetail $d) => $method === null || $of($d) === $method)
            ->values();

        $rows = $details->map(function (PayrollDetail $d) use ($of) {
            $profile = $d->employee?->payProfile;

            return $this->person($d) + [
                'payment_method' => EmployeePayProfile::METHODS[$of($d)] ?? 'Cash',
                'bank_name'      => $profile?->bank_name,
                'account_no'     => $profile?->maskedAccountNumber(), // never the full account number
                'net_pay'        => Money::round($d->net_pay),
            ];
        });

        $summary = $details->groupBy($of)->map(fn (Collection $g, string $key) => [
            'label'  => EmployeePayProfile::METHODS[$key] ?? $key,
            'count'  => $g->count(),
            'amount' => Money::sum($g->pluck('net_pay')),
        ])->values()->all();

        $columns = array_merge($this->personColumns(), [
            $this->col('payment_method', 'Paid by', 'text', false),
            $this->col('bank_name', 'Bank', 'text', false),
            $this->col('account_no', 'Account no.', 'text', false),
            $this->col('net_pay', 'Net pay', 'money'),
        ]);

        return [
            'columns' => $columns,
            'rows'    => $rows->all(),
            'totals'  => $this->totals($columns, $rows),
            'summary' => $summary,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 7. Payroll history of one employee
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    private function history(array $f): array
    {
        $details = $this->details($f)->get()
            ->sortBy(fn (PayrollDetail $d) => $d->period->period_end->toDateString())
            ->values();

        $rows = $details->map(fn (PayrollDetail $d) => [
            'period'           => $d->period->period_start->format('M j, Y') . ' to ' . $d->period->period_end->format('M j, Y'),
            'pay_date'         => $d->period->pay_date?->format('M j, Y'),
            'status'           => $d->period->status,
            'gross_pay'        => Money::round($d->gross_pay),
            'sss'              => Money::round($d->sss),
            'philhealth'       => Money::round($d->philhealth),
            'pagibig'          => Money::round($d->pagibig),
            'tax'              => Money::round($d->tax_deduction),
            'other_deductions' => Money::sub(
                $d->total_deductions,
                Money::add($d->sss, $d->philhealth, $d->pagibig, $d->tax_deduction)
            ),
            'total_deductions' => Money::round($d->total_deductions),
            'net_pay'          => Money::round($d->net_pay),
        ]);

        $columns = [
            $this->col('period', 'Period', 'text', false),
            $this->col('pay_date', 'Pay date', 'text', false),
            $this->col('status', 'Status', 'text', false),
            $this->col('gross_pay', 'Gross pay', 'money'),
            $this->col('sss', 'SSS', 'money'),
            $this->col('philhealth', 'PhilHealth', 'money'),
            $this->col('pagibig', 'Pag-IBIG', 'money'),
            $this->col('tax', 'Tax', 'money'),
            $this->col('other_deductions', 'Other deductions', 'money'),
            $this->col('total_deductions', 'Total deductions', 'money'),
            $this->col('net_pay', 'Net pay', 'money'),
        ];

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $this->totals($columns, $rows)];
    }

    /*
    |--------------------------------------------------------------------------
    | Shared helpers
    |--------------------------------------------------------------------------
    */

    /** Saved results of approved / released periods only, held employees left out. */
    private function details(array $f): Builder
    {
        return PayrollDetail::query()
            ->where('held', false)
            ->whereHas('period', fn ($p) => $p->whereIn('status', PayrollPeriod::LOCKED_STATUSES))
            ->when($f['period_id'] ?? null, fn ($q, $id) => $q->where('payroll_period_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($f['year'] ?? null, fn ($q, $year) => $q->whereHas(
                'period',
                fn ($p) => $p->whereYear('period_end', (int) $year)
            ))
            ->when($f['department_id'] ?? null, fn ($q, $id) => $q->whereIn(
                'employee_id',
                EmployeeInformation::query()->withTrashed()->where('department_id', $id)->select('id')
            ))
            ->when($f['unit_section_id'] ?? null, fn ($q, $id) => $q->whereIn(
                'employee_id',
                EmployeeInformation::query()->withTrashed()->where('unit_section_id', $id)->select('id')
            ))
            ->with([
                'period',
                'employee' => fn ($q) => $q->withTrashed()->with([
                    'user:id,first_name,middle_name,last_name,suffix',
                    'department:id,department_name',
                    'unit_section:id,unit_section_name',
                    'payProfile',
                ]),
            ]);
    }

    /**
     * Department, then name.
     *
     * @param  Collection<int, PayrollDetail>  $details
     * @return Collection<int, PayrollDetail>
     */
    private function ordered(Collection $details): Collection
    {
        return $details->sort(function (PayrollDetail $a, PayrollDetail $b) {
            return strnatcasecmp((string) $a->employee?->department?->department_name, (string) $b->employee?->department?->department_name)
                ?: strnatcasecmp(PersonName::employee($a->employee), PersonName::employee($b->employee))
                ?: $a->id <=> $b->id;
        })->values();
    }

    /** @return array<string, mixed> */
    private function person(PayrollDetail $d): array
    {
        $e = $d->employee;

        return [
            'employment_id' => $e?->employment_id,
            'name'          => PersonName::employee($e),
            'department'    => $e?->department?->department_name,
            'unit_section'  => $e?->unit_section?->unit_section_name,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function personColumns(): array
    {
        return [
            $this->col('employment_id', 'Employee ID', 'text', false),
            $this->col('name', 'Name', 'text', false),
            $this->col('department', 'Department', 'text', false),
        ];
    }

    /** @return array{key: string, label: string, type: string, sum: bool} */
    private function col(string $key, string $label, string $type = 'text', bool $sum = true): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'sum' => $sum && $type !== 'text'];
    }

    /**
     * Totals of every column that is meant to be summed.
     *
     * @param  array<int, array{key: string, type: string, sum: bool}>  $columns
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, int|float|string>
     */
    private function totals(array $columns, Collection $rows): array
    {
        $totals = [];

        foreach ($columns as $c) {
            if (! $c['sum']) {
                continue;
            }

            $k = $c['key'];

            $totals[$k] = match ($c['type']) {
                'money'  => Money::sum($rows->pluck($k)),
                'number' => (int) $rows->sum(fn (array $r) => (int) ($r[$k] ?? 0)),
                default  => round((float) $rows->sum(fn (array $r) => (float) ($r[$k] ?? 0)), 2),
            };
        }

        return $totals;
    }

    /**
     * The saved lines of these results that pass $constraint, grouped by result.
     *
     * @param  Collection<int, PayrollDetail>  $details
     * @return Collection<int, Collection<int, PayrollDetailItem>>
     */
    private function items(Collection $details, callable $constraint): Collection
    {
        if ($details->isEmpty()) {
            return collect();
        }

        return PayrollDetailItem::query()
            ->whereIn('payroll_detail_id', $details->pluck('id'))
            ->where($constraint)
            ->orderBy('sort')
            ->get()
            ->groupBy('payroll_detail_id');
    }

    /**
     * One row per saved line, in the order of the employees.
     *
     * @param  Collection<int, PayrollDetail>  $details
     * @param  Collection<int, Collection<int, PayrollDetailItem>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function itemRows(Collection $details, Collection $items, callable $row): Collection
    {
        $rows = collect();

        foreach ($details as $d) {
            foreach ($items->get($d->id, []) as $item) {
                $rows->push($this->person($d) + $row($item));
            }
        }

        return $rows;
    }

    /** One line under the title: the period, who and what the report is limited to. */
    private function subtitle(string $report, array $f): string
    {
        $lines = [];

        if (! empty($f['period_id']) && ($p = PayrollPeriod::query()->find($f['period_id']))) {
            $lines[] = $p->period_start->format('M j, Y') . ' to ' . $p->period_end->format('M j, Y')
                . ' (pay date ' . ($p->pay_date?->format('M j, Y') ?? 'not set') . ', ' . $p->status . ')';
        }

        if (! empty($f['employee_id'])) {
            $e = EmployeeInformation::query()->withTrashed()->with('user:id,first_name,middle_name,last_name,suffix')->find($f['employee_id']);
            $lines[] = 'Employee: ' . ($e ? PersonName::employee($e) . ' (' . $e->employment_id . ')' : 'unknown');
        }

        if ($report === 'history') {
            $lines[] = ! empty($f['year']) ? 'Year ' . (int) $f['year'] : 'All years';
        }

        if (! empty($f['department_id']) && ($d = Department::query()->find($f['department_id']))) {
            $lines[] = 'Department: ' . $d->department_name;
        }

        if (! empty($f['unit_section_id']) && ($u = UnitSection::query()->find($f['unit_section_id']))) {
            $lines[] = 'Unit / section: ' . $u->unit_section_name;
        }

        if ($report === 'register') {
            $lines[] = 'By ' . match ($f['group_by'] ?? 'employee') {
                'department'   => 'department',
                'unit_section' => 'unit / section',
                default        => 'employee',
            };
        }

        if ($report === 'contributions') {
            $lines[] = self::AGENCIES[$f['agency'] ?? 'sss']['label'];
        }

        if ($report === 'release-list') {
            $lines[] = isset($f['payment_method']) ? (EmployeePayProfile::METHODS[$f['payment_method']] ?? '') : 'Cash and bank';
        }

        return implode('  |  ', array_filter($lines));
    }
}