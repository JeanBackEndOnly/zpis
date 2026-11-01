<?php

namespace App\Services\Payroll;

use App\Support\Payroll\Money;
use Closure;
use DateTimeImmutable;

/**
 * Payroll step P5, the calculation itself. No database, no request: numbers in, lines and totals out,
 * so every rule can be tested with a hand-calculated example.
 *
 * Input ($in), all amounts are strings with two decimals, dates are Y-m-d:
 *   salary_type          Monthly | Daily | Hour | Commission
 *   basic_salary         the salary figure of that type
 *   daily_rate, hourly_rate   null for Commission
 *   salary_segments      Monthly only, optional: [['from','to','salary']] (a raise inside the period)
 *   period_type          monthly | semi_monthly | weekly
 *   period_start, period_end, cutoff_position (first | second | only)
 *   employment_start, employment_end   hire and separation dates (null = whole period)
 *   hours_per_day, late_undertime (per_minute | per_hour | not_deducted), contribution_timing
 *   deduction_priority   list of sss, philhealth, pagibig, tax, loans, other_deductions
 *   multipliers          day_type => component => multiplier (rate_tables)
 *   summary              the payroll_attendance_summaries numbers
 *   overtime             day_type => approved overtime minutes
 *   contributions        agency => ['employee' => monthly amount, 'employer' => monthly amount] | null
 *   table_gaps           agencies that are applicable but have no bracket (flagged)
 *   tax_exempt, tax_lookup (Closure: taxable income => tax | null)
 *   adjustments          [['id','kind' earning|deduction,'name','amount','taxable','reason']]
 *   loans                [['id','name','is_loan','has_balance','amount','balance_before','amortization','reference_no']]
 *
 * Rules:
 *  - Monthly: fixed pay for the period (prorated by calendar days for hire, separation and raise).
 *    Absences, unpaid leave, late and undertime are deducted. Holidays worked add only the premium
 *    (multiplier - 1) because the monthly pay already covers the day.
 *  - Daily and Hour: paid for the regular minutes worked (late and undertime are already out of them),
 *    plus paid leave and the "not worked" pay of holidays (regular holiday = paid, special = not paid).
 *    Worked holiday minutes are paid at the full multiplier.
 *  - Rest-day minutes are paid at the full rest-day multiplier. Night minutes get the night differential.
 *  - Overtime: approved overtime only, hourly rate x overtime multiplier of its day type.
 *  - Attendance deductions can never be more than the earnings.
 *  - Contributions follow the timing setting; withholding tax is taken on taxable pay after
 *    attendance deductions and employee contributions.
 *  - Deductions are taken in the priority order, never more than what is left. The part that does not fit
 *    is carried over (loans are collected again from the balance next period).
 */
final class PayrollCalculator
{
    public const VERSION = 1;

    private const DEFAULT_PRIORITY = ['sss', 'philhealth', 'pagibig', 'tax', 'loans', 'other_deductions'];

    /** @var array<int, array<string, mixed>> */
    private array $lines = [];

    /** @var array<int, array{code: string, message: string}> */
    private array $flags = [];

    /**
     * @param  array<string, mixed>  $in
     * @return array{lines: array<int, array<string, mixed>>, totals: array<string, string>, flags: array<int, array{code: string, message: string}>}
     */
    public function calculate(array $in): array
    {
        $this->lines = [];
        $this->flags = [];

        $type    = (string) $in['salary_type'];
        $s       = $in['summary'] ?? [];
        $daily   = $in['daily_rate'] ?? null;
        $hourly  = $in['hourly_rate'] ?? null;
        $hasRate = $daily !== null && $hourly !== null;

        $basicTotal = '0.00';
        $attendance = [];

        /* ---------------- 1. basic pay ---------------- */
        if (! $hasRate) {
            $this->flag('commission_no_fixed_pay', 'Commission pay has no fixed rate: only adjustments are paid.');
        } elseif ($type === 'Monthly') {
            $basicTotal = $this->monthlyBasic($in);
        } else {
            $basicTotal = $this->workedBasic($in, $s);
        }

        /* ---------------- 2. premiums and overtime ---------------- */
        if ($hasRate) {
            $this->premiums($in, $s, $type === 'Monthly');
            $this->overtime($in);
        }

        /* ---------------- 3. attendance deductions (Monthly only) ---------------- */
        if ($hasRate && $type === 'Monthly') {
            $this->attendanceDeductions($in, $s, $attendance);
        }

        /* ---------------- 4. earning adjustments ---------------- */
        foreach ($in['adjustments'] ?? [] as $a) {
            if (($a['kind'] ?? '') !== 'earning') {
                continue;
            }

            $this->add('adjustment', 'earning', 'adjustment', (string) $a['name'], null, null,
                Money::round($a['amount']), (bool) ($a['taxable'] ?? true),
                ['reason' => $a['reason'] ?? null], null, $a['id'] ?? null);
        }

        $earnings = Money::floorZero($this->sum(fn (array $l) => $l['direction'] === 'earning'));

        if ($hasRate && Money::isZero($earnings)) {
            $this->flag('zero_pay', 'No pay was earned in this period.');
        }

        /* ---------------- 5. cap the attendance deductions at the earnings ---------------- */
        $left = $earnings;

        foreach ($attendance as $i) {
            $amount = $this->lines[$i]['amount'];
            $take   = Money::min($amount, $left);

            if (! Money::equals($take, $amount)) {
                $this->lines[$i]['meta']['uncapped_amount'] = $amount;
                $this->flag('attendance_deduction_capped', 'Attendance deductions are more than the earnings and were capped.');
            }

            $this->lines[$i]['amount'] = $take;
            $left                      = Money::sub($left, $take);
        }

        $attendanceTotal = Money::sub($earnings, $left);

        /* ---------------- 6. contributions (this period's share) ---------------- */
        $employee = ['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00'];
        $employer = ['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00'];

        foreach (array_keys($employee) as $agency) {
            $c = $in['contributions'][$agency] ?? null;

            if ($c === null) {
                continue;
            }

            $employee[$agency] = $this->share((string) $c['employee'], $in);
            $employer[$agency] = $this->share((string) $c['employer'], $in);
        }

        foreach ($in['table_gaps'] ?? [] as $agency) {
            $this->flag('no_contribution_row', strtoupper((string) $agency) . ' has no bracket for this salary and date.');
        }

        /* ---------------- 7. withholding tax ---------------- */
        $taxableEarnings = $this->sum(fn (array $l) => $l['direction'] === 'earning' && $l['taxable']);
        $taxableIncome   = Money::floorZero(Money::sub(
            Money::sub($taxableEarnings, $attendanceTotal),
            Money::sum($employee)
        ));

        $tax = '0.00';

        if (! ($in['tax_exempt'] ?? false) && ($in['tax_lookup'] ?? null) instanceof Closure) {
            $found = ($in['tax_lookup'])($taxableIncome);

            if ($found === null) {
                $this->flag('no_tax_bracket', 'No tax bracket covers the taxable income of this period.');
            } else {
                $tax = Money::round($found);
            }
        }

        /* ---------------- 8. deductions in priority order ---------------- */
        $entries = $this->entries($employee, $tax, $in);
        $order   = array_values(array_unique(array_merge($in['deduction_priority'] ?? self::DEFAULT_PRIORITY, self::DEFAULT_PRIORITY)));

        $available = Money::floorZero(Money::sub($earnings, $attendanceTotal));
        $carried   = '0.00';
        $taken     = ['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00', 'tax' => '0.00'];
        $takenSum  = '0.00';

        foreach ($order as $category) {
            foreach ($entries[$category] ?? [] as $e) {
                $due  = $e['due'];
                $take = Money::isNegative($due) ? $due : Money::min($due, $available); // a negative due is a refund

                $available = Money::sub($available, $take);
                $unpaid    = Money::sub($due, $take);
                $carried   = Money::add($carried, $unpaid);
                $takenSum  = Money::add($takenSum, $take);

                if (isset($taken[$category])) {
                    $taken[$category] = $take;
                }

                if (Money::isZero($take) && Money::isZero($due)) {
                    continue;
                }

                $meta = $e['meta'] + ['due' => $due, 'unpaid' => $unpaid];

                if (($e['has_balance'] ?? false) === true) {
                    $after                = Money::floorZero(Money::sub($e['balance_before'], $take));
                    $meta['balance_before'] = $e['balance_before'];
                    $meta['balance_after']  = $after;
                    $cents                  = Money::cents($e['amortization']);
                    $meta['installments_left'] = $cents > 0 ? (int) ceil(Money::cents($after) / $cents) : null;
                }

                if (! Money::isZero($unpaid)) {
                    $this->flag('deduction_carried_over', "{$e['description']}: {$unpaid} did not fit and is carried over.");
                }

                $this->add($e['line_type'], 'deduction', $e['code'], $e['description'], null, null, $take, false,
                    $meta, $e['deduction_id'] ?? null, $e['adjustment_id'] ?? null);
            }
        }

        /* ---------------- 9. employer shares (for the reports) ---------------- */
        foreach ($employer as $agency => $amount) {
            if (! Money::isZero($amount)) {
                $this->add('contribution', 'employer', $agency . '_employer', strtoupper($agency) . ' employer share',
                    null, null, $amount);
            }
        }

        /* ---------------- 10. totals ---------------- */
        $totalDeductions = Money::add($attendanceTotal, $takenSum);
        $net             = Money::floorZero(Money::sub($earnings, $totalDeductions));

        $totals = [
            'basic_pay'              => $basicTotal,
            'overtime_pay'           => $this->sum(fn (array $l) => $l['line_type'] === 'overtime'),
            'total_earnings'         => $earnings,
            'gross_pay'              => $earnings,
            'total_deductions'       => $totalDeductions,
            'sss'                    => $taken['sss'],
            'philhealth'             => $taken['philhealth'],
            'pagibig'                => $taken['pagibig'],
            'tax_deduction'          => $taken['tax'],
            'net_pay'                => $net,
            'employer_sss'           => $employer['sss'],
            'employer_philhealth'    => $employer['philhealth'],
            'employer_pagibig'       => $employer['pagibig'],
            'carried_over_deduction' => $carried,
        ];

        return ['lines' => $this->ordered(), 'totals' => $totals, 'flags' => $this->flags];
    }

    /*
    |--------------------------------------------------------------------------
    | Basic pay
    |--------------------------------------------------------------------------
    */

    private function monthlyBasic(array $in): string
    {
        $start  = (string) $in['period_start'];
        $end    = (string) $in['period_end'];
        $length = $this->days($start, $end);
        $from   = $in['employment_start'] ?? null;
        $to     = $in['employment_end'] ?? null;

        $segments = $in['salary_segments'] ?? [['from' => $start, 'to' => $end, 'salary' => $in['basic_salary']]];

        $total   = '0.00';
        $covered = 0;

        foreach ($segments as $seg) {
            $a = max((string) $seg['from'], $start, $from ?? $start);
            $b = min((string) $seg['to'], $end, $to ?? $end);

            if ($a > $b) {
                continue;
            }

            $n        = $this->days($a, $b);
            $covered += $n;
            $total    = Money::add($total, Money::mul(
                $this->periodAmount((string) $seg['salary'], (string) $in['period_type']),
                $n / $length
            ));
        }

        $prorated = $covered < $length;

        if ($prorated) {
            $this->flag('prorated', "Paid for {$covered} of {$length} days (hire, separation or no salary yet).");
        }

        $this->add('earning', 'earning', 'basic_pay',
            $prorated ? "Basic pay ({$covered} of {$length} days)" : 'Basic pay',
            $covered, null, $total, true);

        return $total;
    }

    /** Daily and Hour: paid for the minutes worked, plus paid leave and holiday pay for days not worked. */
    private function workedBasic(array $in, array $s): string
    {
        $hourly = (string) $in['hourly_rate'];
        $daily  = (string) $in['daily_rate'];
        $hpd    = max(1.0, (float) ($in['hours_per_day'] ?? 8));
        $total  = '0.00';

        $regular = $this->n($s, 'regular_minutes');

        if ($regular > 0) {
            $amount = Money::mul($hourly, $regular / 60);
            $total  = Money::add($total, $amount);
            $this->add('earning', 'earning', 'basic_pay', 'Regular hours worked', $this->hours($regular), $hourly, $amount, true);
        }

        $leave = $this->n($s, 'paid_leave_days');

        if ($leave > 0) {
            $amount = Money::mul($daily, $leave);
            $total  = Money::add($total, $amount);
            $this->add('earning', 'earning', 'paid_leave', 'Paid leave', $leave, $daily, $amount, true);
        }

        foreach (['regular_holiday' => 'regular', 'special_holiday' => 'special'] as $dayType => $key) {
            $days = $this->n($s, $key . '_holiday_days');
            $mins = $this->n($s, $key . '_holiday_minutes');

            // days worked are estimated in half-days from the minutes worked on holidays
            $worked    = min($days, (int) ceil($mins / ($hpd * 30)));
            $notWorked = $days - $worked;
            $m         = $this->mult($in, $dayType, 'not_worked');

            if ($notWorked <= 0 || $m === null) {
                continue;
            }

            $amount = Money::mul(Money::mul($daily, $notWorked), $m);

            if (Money::isZero($amount)) {
                continue;
            }

            $total = Money::add($total, $amount);
            $this->add('earning', 'earning', $dayType . '_pay', $this->label($dayType) . ' pay (not worked)',
                $notWorked, $daily, $amount, true);
        }

        return $total;
    }

    /*
    |--------------------------------------------------------------------------
    | Premiums, night differential, overtime
    |--------------------------------------------------------------------------
    */

    private function premiums(array $in, array $s, bool $monthly): void
    {
        $hourly = (string) $in['hourly_rate'];

        foreach (['regular_holiday' => 'regular', 'special_holiday' => 'special'] as $dayType => $key) {
            $mins = $this->n($s, $key . '_holiday_minutes');
            $m    = $mins > 0 ? $this->mult($in, $dayType, 'worked') : null;

            if ($m === null) {
                continue;
            }

            // Monthly pay already covers the day, so only the extra part is paid
            $factor = $monthly ? (float) $m - 1 : (float) $m;

            if ($factor <= 0) {
                continue;
            }

            $this->add('earning', 'earning', $dayType . '_worked',
                $this->label($dayType) . ($monthly ? ' premium' : ' pay (worked)'),
                $this->hours($mins), $hourly, Money::mul($hourly, ($mins / 60) * $factor), true,
                ['multiplier' => $m]);
        }

        $rest = $this->n($s, 'rest_day_minutes');
        $m    = $rest > 0 ? $this->mult($in, 'rest_day', 'worked') : null;

        if ($m !== null) {
            $this->add('earning', 'earning', 'rest_day_pay', 'Rest day pay', $this->hours($rest), $hourly,
                Money::mul($hourly, ($rest / 60) * (float) $m), true, ['multiplier' => $m]);
        }

        if ($this->n($s, 'rest_day_minutes') > 0
            && ($this->n($s, 'regular_holiday_minutes') + $this->n($s, 'special_holiday_minutes')) > 0) {
            $this->flag('rest_day_and_holiday', 'Rest-day and holiday minutes are both present: check that a holiday worked on a rest day is not paid twice.');
        }

        $night = $this->n($s, 'night_minutes');
        $m     = $night > 0 ? $this->mult($in, 'all', 'night_differential') : null;

        if ($m !== null) {
            $this->add('earning', 'earning', 'night_differential', 'Night differential', $this->hours($night), $hourly,
                Money::mul($hourly, ($night / 60) * (float) $m), true, ['multiplier' => $m]);
        }
    }

    private function overtime(array $in): void
    {
        $hourly = (string) $in['hourly_rate'];

        foreach ($in['overtime'] ?? [] as $dayType => $mins) {
            $mins = (int) $mins;

            if ($mins <= 0) {
                continue;
            }

            $m = $this->mult($in, (string) $dayType, 'overtime', true);

            if ($m === null) {
                continue;
            }

            $this->add('overtime', 'earning', 'overtime_' . $dayType, 'Overtime - ' . $this->label((string) $dayType),
                $this->hours($mins), $hourly, Money::mul($hourly, ($mins / 60) * (float) $m), true,
                ['multiplier' => $m]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Attendance deductions
    |--------------------------------------------------------------------------
    */

    /** @param array<int, int> $attendance receives the index of every line added */
    private function attendanceDeductions(array $in, array $s, array &$attendance): void
    {
        $daily  = (string) $in['daily_rate'];
        $hourly = (string) $in['hourly_rate'];

        foreach (['absence' => ['Absences', 'absent_days'], 'unpaid_leave' => ['Unpaid leave', 'unpaid_leave_days']] as $code => [$label, $key]) {
            $days = $this->n($s, $key);

            if ($days > 0) {
                $this->deduct($attendance, $code, $label, $days, $daily, Money::mul($daily, $days));
            }
        }

        $treatment = (string) ($in['late_undertime'] ?? 'per_minute');

        if ($treatment === 'not_deducted') {
            return;
        }

        foreach (['late' => 'Late', 'undertime' => 'Undertime'] as $code => $label) {
            $mins = $this->n($s, $code . '_minutes');

            if ($mins <= 0) {
                continue;
            }

            if ($treatment === 'per_hour') {
                $hours = (int) ceil($mins / 60);
                $this->deduct($attendance, $code, $label, $hours, $hourly, Money::mul($hourly, $hours));
            } else {
                $this->deduct($attendance, $code, $label, $this->hours($mins), $hourly, Money::mul($hourly, $mins / 60));
            }
        }
    }

    private function deduct(array &$attendance, string $code, string $label, mixed $qty, string $rate, string $amount): void
    {
        if (Money::isZero($amount)) {
            return;
        }

        $attendance[] = $this->add('deduction', 'deduction', $code, $label, $qty, $rate, $amount, false, ['attendance' => true]);
    }

    /*
    |--------------------------------------------------------------------------
    | Contributions and deduction entries
    |--------------------------------------------------------------------------
    */

    /** The part of a monthly contribution that falls in this period (timing setting). */
    private function share(string $monthly, array $in): string
    {
        $periodType = (string) ($in['period_type'] ?? 'semi_monthly');

        if ($periodType === 'monthly') {
            return Money::round($monthly);
        }

        if ($periodType === 'weekly') {
            return Money::div(Money::mul($monthly, 12), 52);
        }

        $position = (string) ($in['cutoff_position'] ?? 'second');

        return match ((string) ($in['contribution_timing'] ?? 'second_cutoff')) {
            'first_cutoff'  => $position === 'first' ? Money::round($monthly) : '0.00',
            'second_cutoff' => $position === 'second' ? Money::round($monthly) : '0.00',
            default         => $position === 'first'
                ? Money::div($monthly, 2)
                : Money::sub($monthly, Money::div($monthly, 2)),
        };
    }

    /**
     * Everything that may be taken from the employee, grouped by priority category.
     *
     * @param  array<string, string>  $employee
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function entries(array $employee, string $tax, array $in): array
    {
        $entries = [];

        foreach (['sss' => 'SSS', 'philhealth' => 'PhilHealth', 'pagibig' => 'Pag-IBIG'] as $code => $label) {
            if (! Money::isZero($employee[$code])) {
                $entries[$code][] = [
                    'line_type' => 'contribution', 'code' => $code, 'description' => $label,
                    'due' => $employee[$code], 'meta' => [],
                ];
            }
        }

        if (! Money::isZero($tax)) {
            $entries['tax'][] = [
                'line_type' => 'tax', 'code' => 'withholding_tax', 'description' => 'Withholding tax',
                'due' => $tax, 'meta' => [],
            ];
        }

        foreach ($in['loans'] ?? [] as $d) {
            $entries[($d['is_loan'] ?? false) ? 'loans' : 'other_deductions'][] = [
                'line_type'      => 'deduction',
                'code'           => 'deduction_' . $d['id'],
                'description'    => (string) $d['name'],
                'due'            => Money::round($d['amount']),
                'deduction_id'   => $d['id'],
                'has_balance'    => (bool) ($d['has_balance'] ?? false),
                'balance_before' => Money::round($d['balance_before'] ?? 0),
                'amortization'   => Money::round($d['amortization'] ?? 0),
                'meta'           => ['reference_no' => $d['reference_no'] ?? null],
            ];
        }

        foreach ($in['adjustments'] ?? [] as $a) {
            if (($a['kind'] ?? '') === 'deduction') {
                $entries['other_deductions'][] = [
                    'line_type' => 'adjustment', 'code' => 'adjustment', 'description' => (string) $a['name'],
                    'due' => Money::round($a['amount']), 'adjustment_id' => $a['id'] ?? null,
                    'meta' => ['reason' => $a['reason'] ?? null],
                ];
            }
        }

        return $entries;
    }

    /*
    |--------------------------------------------------------------------------
    | Small helpers
    |--------------------------------------------------------------------------
    */

    private function add(
        string $lineType,
        string $direction,
        string $code,
        string $description,
        mixed $quantity,
        mixed $rate,
        string $amount,
        bool $taxable = false,
        array $meta = [],
        mixed $deductionId = null,
        mixed $adjustmentId = null,
    ): int {
        $this->lines[] = [
            'line_type'     => $lineType,
            'direction'     => $direction,
            'code'          => $code,
            'description'   => $description,
            'quantity'      => $quantity,
            'rate'          => $rate,
            'amount'        => $amount,
            'taxable'       => $taxable,
            'deduction_id'  => $deductionId,
            'adjustment_id' => $adjustmentId,
            'meta'          => $meta,
        ];

        return array_key_last($this->lines);
    }

    private function flag(string $code, string $message): void
    {
        foreach ($this->flags as $f) {
            if ($f['code'] === $code && $f['message'] === $message) {
                return;
            }
        }

        $this->flags[] = ['code' => $code, 'message' => $message];
    }

    private function sum(callable $filter): string
    {
        return Money::sum(array_map(
            fn (array $l) => $l['amount'],
            array_filter($this->lines, $filter)
        ));
    }

    /** Earnings first, then deductions, then employer shares; the order of adding is kept inside each group. */
    private function ordered(): array
    {
        $rank = ['earning' => 0, 'deduction' => 1, 'employer' => 2];
        $rows = [];

        foreach ($this->lines as $i => $line) {
            $rows[] = [$rank[$line['direction']] ?? 3, $i, $line];
        }

        usort($rows, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_values(array_map(fn (array $r) => $r[2], $rows));
    }

    private function mult(array $in, string $dayType, string $component, bool $fallbackOrdinary = false): ?string
    {
        $m = $in['multipliers'][$dayType][$component] ?? null;

        if ($m === null && $fallbackOrdinary) {
            $m = $in['multipliers']['ordinary'][$component] ?? null;
        }

        if ($m === null) {
            $this->flag('missing_multiplier', "No {$component} multiplier for \"{$dayType}\" in the rate table.");
        }

        return $m === null ? null : (string) $m;
    }

    private function periodAmount(string $salary, string $periodType): string
    {
        return match ($periodType) {
            'semi_monthly' => Money::div($salary, 2),
            'weekly'       => Money::div(Money::mul($salary, 12), 52),
            default        => Money::round($salary),
        };
    }

    private function days(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
    }

    private function n(array $summary, string $key): int
    {
        return (int) ($summary[$key] ?? 0);
    }

    private function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
    }

    private function label(string $dayType): string
    {
        return ucfirst(str_replace('_', ' ', $dayType));
    }
}