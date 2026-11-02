<?php

namespace App\Services\Payroll;

use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Support\Payroll\Money;
use App\Support\Payroll\PersonName;

/**
 * Payroll step P7: collects everything printed on a payslip into one array (the "saved copy").
 * The array is stored in payslips.data and the PDF is drawn from it, so a released payslip never
 * changes when a rate, a table or attendance changes later.
 *
 * Contents: employee, period and pay date, rate used, days and hours worked, absences, late and undertime,
 * paid and unpaid leave, earnings, deductions (each its own line), net pay, loan and deduction tracking
 * (balance before, deducted, balance after, installments left) and year-to-date totals.
 * Employer shares are not shown to the employee.
 */
class PayslipBuilder
{
    public const VERSION = 1;
    public const COMPANY = 'Zamboanga Puericulture Center';

    /** @return array<string, mixed> */
    public function build(PayrollDetail $detail, bool $draft): array
    {
        $detail->loadMissing([
            'period',
            'items',
            'employee' => fn ($q) => $q->withTrashed()->with([
                'user:id,first_name,middle_name,last_name,suffix',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
            ]),
        ]);

        $e        = $detail->employee;
        $period   = $detail->period;
        $snapshot = $detail->snapshot ?? [];

        $line = fn ($i) => [
            'code'        => $i->code,
            'description' => $i->description,
            'quantity'    => $i->quantity === null ? null : rtrim(rtrim((string) $i->quantity, '0'), '.'),
            'rate'        => $i->rate === null ? null : Money::round($i->rate),
            'amount'      => Money::round($i->amount),
        ];

        $items = $detail->items;

        return [
            'version'      => self::VERSION,
            'draft'        => $draft,
            'company'      => self::COMPANY,
            'employee'     => [
                'id'            => $detail->employee_id,
                'employment_id' => $e?->employment_id,
                'name'          => PersonName::employee($e),
                'department'    => $e?->department?->department_name,
                'unit_section'  => $e?->unit_section?->unit_section_name,
                'position'      => $e?->position?->position_title,
            ],
            'period'       => [
                'id'       => $period->id,
                'start'    => $period->period_start->toDateString(),
                'end'      => $period->period_end->toDateString(),
                'pay_date' => $period->pay_date?->toDateString(),
            ],
            'pay'          => [
                'salary_type'  => $detail->salary_type,
                'basic_salary' => $snapshot['salary']['basic_salary'] ?? null,
                'daily_rate'   => $snapshot['rates']['daily'] ?? null,
                'hourly_rate'  => $snapshot['rates']['hourly'] ?? null,
            ],
            'attendance'   => self::attendance($snapshot['attendance'] ?? [], $snapshot['overtime_minutes'] ?? []),
            'earnings'     => $items->where('direction', 'earning')->map($line)->values()->all(),
            'deductions'   => $items->where('direction', 'deduction')->map($line)->values()->all(),
            'totals'       => [
                'gross'            => Money::round($detail->gross_pay),
                'total_deductions' => Money::round($detail->total_deductions),
                'net'              => Money::round($detail->net_pay),
                'carried_over'     => Money::round($detail->carried_over_deduction),
            ],
            'tracking'     => self::tracking($items->where('direction', 'deduction')->map(fn ($i) => [
                'description' => $i->description,
                'amount'      => (string) $i->amount,
                'meta'        => $i->meta ?? [],
            ])->values()->all()),
            'ytd'          => $this->ytd($detail, $period),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Days and hours worked, absences, late and undertime, leave.
     *
     * @param  array<string, mixed>  $a  the attendance numbers saved with the result
     * @param  array<string, int>    $overtime  approved overtime minutes by day type
     * @return array<string, int|float>
     */
    public static function attendance(array $a, array $overtime = []): array
    {
        $n = fn (string $k) => (int) ($a[$k] ?? 0);

        $worked = $n('regular_minutes') + $n('regular_holiday_minutes') + $n('special_holiday_minutes') + $n('rest_day_minutes');

        return [
            'days_worked'       => $n('present_days'),
            'hours_worked'      => round($worked / 60, 2),
            'absent_days'       => $n('absent_days'),
            'late_minutes'      => $n('late_minutes'),
            'undertime_minutes' => $n('undertime_minutes'),
            'paid_leave_days'   => $n('paid_leave_days'),
            'unpaid_leave_days' => $n('unpaid_leave_days'),
            'holiday_days'      => $n('regular_holiday_days') + $n('special_holiday_days'),
            'night_hours'       => round($n('night_minutes') / 60, 2),
            'overtime_hours'    => round(array_sum($overtime ?: [$n('overtime_minutes')]) / 60, 2),
        ];
    }

    /**
     * Loans and deductions that have a balance: before, deducted this period, after, installments left.
     *
     * @param  array<int, array{description: string, amount: string, meta: array<string, mixed>}>  $deductions
     * @return array<int, array<string, mixed>>
     */
    public static function tracking(array $deductions): array
    {
        $rows = [];

        foreach ($deductions as $d) {
            $m = $d['meta'] ?? [];

            if (! isset($m['balance_before'])) {
                continue;
            }

            $rows[] = [
                'description'       => $d['description'],
                'reference_no'      => $m['reference_no'] ?? null,
                'due'               => Money::round($m['due'] ?? $d['amount']),
                'deducted'          => Money::round($d['amount']),
                'unpaid'            => Money::round($m['unpaid'] ?? 0),
                'balance_before'    => Money::round($m['balance_before']),
                'balance_after'     => Money::round($m['balance_after'] ?? $m['balance_before']),
                'installments_left' => $m['installments_left'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Year-to-date totals: released results of the same calendar year up to this period, plus this one.
     *
     * @return array<string, string>
     */
    public function ytd(PayrollDetail $detail, PayrollPeriod $period): array
    {
        $rows = PayrollDetail::query()
            ->where('employee_id', $detail->employee_id)
            ->where('held', false)
            ->where(function ($q) use ($detail, $period) {
                $q->where('id', $detail->id)
                    ->orWhereHas('period', fn ($p) => $p
                        ->whereYear('period_end', $period->period_end->year)
                        ->whereDate('period_end', '<=', $period->period_end->toDateString())
                        ->whereIn('status', [PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED]));
            })
            ->get(['gross_pay', 'total_deductions', 'net_pay', 'sss', 'philhealth', 'pagibig', 'tax_deduction'])
            ->map(fn (PayrollDetail $d) => [
                'gross_pay'        => (string) $d->gross_pay,
                'total_deductions' => (string) $d->total_deductions,
                'net_pay'          => (string) $d->net_pay,
                'sss'              => (string) $d->sss,
                'philhealth'       => (string) $d->philhealth,
                'pagibig'          => (string) $d->pagibig,
                'tax_deduction'    => (string) $d->tax_deduction,
            ])
            ->all();

        return self::sumYtd($rows);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array<string, string>
     */
    public static function sumYtd(array $rows): array
    {
        $sum = fn (string $key) => Money::sum(array_column($rows, $key));

        return [
            'gross'            => $sum('gross_pay'),
            'total_deductions' => $sum('total_deductions'),
            'net'              => $sum('net_pay'),
            'sss'              => $sum('sss'),
            'philhealth'       => $sum('philhealth'),
            'pagibig'          => $sum('pagibig'),
            'tax'              => $sum('tax_deduction'),
        ];
    }
}