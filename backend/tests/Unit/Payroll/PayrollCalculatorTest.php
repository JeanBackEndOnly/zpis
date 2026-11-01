<?php

namespace Tests\Unit\Payroll;

use App\Services\Payroll\PayrollCalculator;
use Tests\TestCase;

/** Payroll step P5: hand-calculated examples. No database. */
class PayrollCalculatorTest extends TestCase
{
    private const MULTIPLIERS = [
        'ordinary'        => ['worked' => '1.0000', 'overtime' => '1.2500', 'not_worked' => '0.0000'],
        'rest_day'        => ['worked' => '1.3000', 'overtime' => '1.6900', 'not_worked' => '0.0000'],
        'regular_holiday' => ['worked' => '2.0000', 'overtime' => '2.6000', 'not_worked' => '1.0000'],
        'special_holiday' => ['worked' => '1.3000', 'overtime' => '1.6900', 'not_worked' => '0.0000'],
        'all'             => ['night_differential' => '0.1000'],
    ];

    private function input(array $over = []): array
    {
        return array_replace([
            'salary_type'         => 'Monthly',
            'basic_salary'        => '26100.00',
            'daily_rate'          => '1200.00',  // 26100 x 12 / 261
            'hourly_rate'         => '150.00',   // 1200 / 8
            'period_type'         => 'semi_monthly',
            'period_start'        => '2026-06-01',
            'period_end'          => '2026-06-15',
            'cutoff_position'     => 'first',
            'hours_per_day'       => '8.00',
            'late_undertime'      => 'per_minute',
            'contribution_timing' => 'second_cutoff',
            'multipliers'         => self::MULTIPLIERS,
        ], $over);
    }

    private function line(array $result, string $code): ?array
    {
        foreach ($result['lines'] as $line) {
            if ($line['code'] === $code) {
                return $line;
            }
        }

        return null;
    }

    public function test_monthly_with_absence_late_contributions_tax_and_deductions(): void
    {
        $seen = null;

        $result = (new PayrollCalculator())->calculate($this->input([
            'cutoff_position' => 'second',
            'summary'         => ['absent_days' => 1, 'late_minutes' => 30],
            'contributions'   => [
                'sss'        => ['employee' => '1000.00', 'employer' => '2000.00'],
                'philhealth' => ['employee' => '650.00', 'employer' => '650.00'],
                'pagibig'    => ['employee' => '200.00', 'employer' => '200.00'],
            ],
            'tax_lookup'      => function (string $taxable) use (&$seen) {
                $seen = $taxable;

                return '500.00';
            },
            'loans'           => [
                ['id' => 7, 'name' => 'SSS loan', 'is_loan' => true, 'has_balance' => true, 'amount' => '500.00',
                    'balance_before' => '5000.00', 'amortization' => '500.00'],
                ['id' => 8, 'name' => 'Other deduction', 'is_loan' => false, 'has_balance' => false, 'amount' => '100.00',
                    'balance_before' => '0.00', 'amortization' => '100.00'],
            ],
        ]));

        // 13050 - absence 1200 - late 30 min x 150/60 = 75 -> attendance deductions 1275
        // taxable = 13050 - 1275 - (1000 + 650 + 200) = 9925
        $this->assertSame('9925.00', $seen);

        $t = $result['totals'];
        $this->assertSame('13050.00', $t['total_earnings']);
        $this->assertSame('13050.00', $t['basic_pay']);
        $this->assertSame('1000.00', $t['sss']);
        $this->assertSame('650.00', $t['philhealth']);
        $this->assertSame('200.00', $t['pagibig']);
        $this->assertSame('500.00', $t['tax_deduction']);
        $this->assertSame('4225.00', $t['total_deductions']); // 1275 + 1850 + 500 + 500 + 100
        $this->assertSame('8825.00', $t['net_pay']);
        $this->assertSame('2000.00', $t['employer_sss']);
        $this->assertSame('0.00', $t['carried_over_deduction']);

        $loan = $this->line($result, 'deduction_7');
        $this->assertSame('4500.00', $loan['meta']['balance_after']);
        $this->assertSame(9, $loan['meta']['installments_left']);
    }

    public function test_contributions_follow_the_timing_setting(): void
    {
        $c = ['sss' => ['employee' => '1000.00', 'employer' => '1000.00']];

        $first = (new PayrollCalculator())->calculate($this->input(['contributions' => $c, 'cutoff_position' => 'first']));
        $this->assertSame('0.00', $first['totals']['sss']); // second_cutoff only

        $both = ['contribution_timing' => 'split', 'contributions' => ['sss' => ['employee' => '1000.01', 'employer' => '0.00']]];
        $a = (new PayrollCalculator())->calculate($this->input($both + ['cutoff_position' => 'first']));
        $b = (new PayrollCalculator())->calculate($this->input($both + ['cutoff_position' => 'second']));

        $this->assertSame('500.01', $a['totals']['sss']);
        $this->assertSame('500.00', $b['totals']['sss']); // together exactly 1000.01
    }

    public function test_a_hire_inside_the_period_is_prorated_by_calendar_days(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input(['employment_start' => '2026-06-07']));

        // 7 June to 15 June = 9 of 15 days: 13050 x 9 / 15
        $this->assertSame('7830.00', $result['totals']['basic_pay']);
        $this->assertSame('prorated', $result['flags'][0]['code']);
    }

    public function test_a_raise_inside_the_period_is_paid_per_segment(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'salary_segments' => [
                ['from' => '2026-06-01', 'to' => '2026-06-07', 'salary' => '26100.00'],
                ['from' => '2026-06-08', 'to' => '2026-06-15', 'salary' => '31320.00'],
            ],
        ]));

        // 13050 x 7/15 = 6090.00 and 15660 x 8/15 = 8352.00
        $this->assertSame('14442.00', $result['totals']['basic_pay']);
    }

    public function test_late_is_deducted_per_hour_rounded_up_when_the_setting_says_so(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'late_undertime' => 'per_hour',
            'summary'        => ['absent_days' => 1, 'late_minutes' => 61],
        ]));

        // absence 1200 + late ceil(61/60) = 2 hours x 150 = 300
        $this->assertSame('1500.00', $result['totals']['total_deductions']);
        $this->assertSame('11550.00', $result['totals']['net_pay']);
    }

    public function test_daily_paid_is_paid_for_hours_worked_leave_and_regular_holiday(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'salary_type'  => 'Daily',
            'basic_salary' => '600.00',
            'daily_rate'   => '600.00',
            'hourly_rate'  => '75.00',
            'summary'      => [
                'regular_minutes' => 4800, 'paid_leave_days' => 1,
                'regular_holiday_days' => 1, 'special_holiday_days' => 1,
            ],
        ]));

        // 80 h x 75 = 6000, paid leave 600, regular holiday not worked 600, special holiday not paid
        $this->assertSame('7200.00', $result['totals']['total_earnings']);
        $this->assertSame('7200.00', $result['totals']['basic_pay']);
        $this->assertNull($this->line($result, 'special_holiday_pay'));
    }

    public function test_hourly_premiums_night_differential_and_overtime(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'salary_type'  => 'Hour',
            'basic_salary' => '100.00',
            'daily_rate'   => '800.00',
            'hourly_rate'  => '100.00',
            'summary'      => [
                'regular_holiday_days' => 1, 'regular_holiday_minutes' => 480,
                'rest_day_minutes' => 480, 'night_minutes' => 120,
            ],
            'overtime'     => ['ordinary' => 120, 'regular_holiday' => 60],
        ]));

        $this->assertSame('1600.00', $this->line($result, 'regular_holiday_worked')['amount']); // 8 h x 100 x 2.0
        $this->assertSame('1040.00', $this->line($result, 'rest_day_pay')['amount']);            // 8 h x 100 x 1.3
        $this->assertSame('20.00', $this->line($result, 'night_differential')['amount']);        // 2 h x 100 x 0.1
        $this->assertSame('250.00', $this->line($result, 'overtime_ordinary')['amount']);        // 2 h x 100 x 1.25
        $this->assertSame('260.00', $this->line($result, 'overtime_regular_holiday')['amount']); // 1 h x 100 x 2.6
        $this->assertSame('510.00', $result['totals']['overtime_pay']);
        $this->assertSame('3170.00', $result['totals']['total_earnings']);
    }

    public function test_monthly_paid_gets_only_the_holiday_premium(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'summary' => ['regular_holiday_days' => 1, 'regular_holiday_minutes' => 480],
        ]));

        // 8 h x 150 x (2.0 - 1) = 1200 on top of 13050
        $this->assertSame('14250.00', $result['totals']['total_earnings']);
    }

    public function test_net_pay_never_goes_below_zero_and_the_rest_is_carried_over(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'basic_salary' => '2000.00',
            'loans'        => [
                ['id' => 1, 'name' => 'Company loan', 'is_loan' => true, 'has_balance' => true, 'amount' => '800.00',
                    'balance_before' => '3000.00', 'amortization' => '800.00'],
                ['id' => 2, 'name' => 'Other deduction', 'is_loan' => false, 'has_balance' => false, 'amount' => '500.00',
                    'balance_before' => '0.00', 'amortization' => '500.00'],
            ],
        ]));

        // earnings 1000: the loan comes first (800), then 200 of the 500
        $t = $result['totals'];
        $this->assertSame('1000.00', $t['total_earnings']);
        $this->assertSame('1000.00', $t['total_deductions']);
        $this->assertSame('0.00', $t['net_pay']);
        $this->assertSame('300.00', $t['carried_over_deduction']);
        $this->assertSame('2200.00', $this->line($result, 'deduction_1')['meta']['balance_after']);
        $this->assertSame('200.00', $this->line($result, 'deduction_2')['amount']);
    }

    public function test_attendance_deductions_cannot_exceed_the_earnings(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'basic_salary' => '2000.00', // 1000 for the period
            'summary'      => ['absent_days' => 5],  // 5 x 1200 = 6000
        ]));

        $this->assertSame('1000.00', $result['totals']['total_deductions']);
        $this->assertSame('0.00', $result['totals']['net_pay']);
    }

    public function test_commission_is_paid_from_adjustments_only(): void
    {
        $result = (new PayrollCalculator())->calculate($this->input([
            'salary_type' => 'Commission',
            'daily_rate'  => null,
            'hourly_rate' => null,
            'adjustments' => [
                ['id' => 3, 'kind' => 'earning', 'name' => 'Commission', 'amount' => '5000.00', 'taxable' => true, 'reason' => 'May sales'],
            ],
            'tax_lookup'  => fn (string $taxable) => '250.00',
        ]));

        $this->assertSame('5000.00', $result['totals']['total_earnings']);
        $this->assertSame('4750.00', $result['totals']['net_pay']);
        $this->assertSame('commission_no_fixed_pay', $result['flags'][0]['code']);
    }
}