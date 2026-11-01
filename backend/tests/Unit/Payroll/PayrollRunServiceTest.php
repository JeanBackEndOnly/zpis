<?php

namespace Tests\Unit\Payroll;

use App\Services\Payroll\PayrollRunService;
use Tests\TestCase;

/** Payroll step P6: the exception flags of the run review. No database. */
class PayrollRunServiceTest extends TestCase
{
    private function flags(array $over = []): array
    {
        return PayrollRunService::exceptionFlags($over + [
            'net_pay'         => '8000.00',
            'carried_over'    => '0.00',
            'gross_pay'       => '10000.00',
            'previous_gross'  => '10000.00',
            'salary_type'     => 'Monthly',
            'present_days'    => 11,
            'paid_leave_days' => 0,
            'missing_ids'     => [],
            'calc_flags'      => [],
        ]);
    }

    private function codes(array $flags): array
    {
        return array_column($flags, 'code');
    }

    public function test_a_normal_result_has_no_flags(): void
    {
        $this->assertSame([], $this->flags());
    }

    public function test_net_pay_of_zero_with_carried_over_deductions_is_flagged(): void
    {
        $flags = $this->flags(['net_pay' => '0.00', 'carried_over' => '300.00']);

        $this->assertSame(['negative_net'], $this->codes($flags));
        $this->assertSame('error', $flags[0]['severity']);

        // zero net without anything carried over is not an exception
        $this->assertSame([], $this->flags(['net_pay' => '0.00', 'carried_over' => '0.00']));
    }

    public function test_no_hours_and_no_leave_is_flagged_except_for_commission(): void
    {
        $this->assertSame(['zero_hours'], $this->codes($this->flags(['present_days' => 0])));
        $this->assertSame([], $this->flags(['present_days' => 0, 'paid_leave_days' => 2]));
        $this->assertSame([], $this->flags(['present_days' => 0, 'salary_type' => 'Commission']));
    }

    public function test_a_big_change_from_the_previous_period_is_flagged(): void
    {
        $up = $this->flags(['gross_pay' => '12500.00']);          // +25%
        $this->assertSame(['large_change'], $this->codes($up));
        $this->assertStringContainsString('+25.0%', $up[0]['message']);

        $this->assertSame(['large_change'], $this->codes($this->flags(['gross_pay' => '8000.00']))); // -20%
        $this->assertSame([], $this->flags(['gross_pay' => '11000.00']));                           // +10%
        $this->assertSame([], $this->flags(['gross_pay' => '12500.00', 'previous_gross' => null])); // no previous run
        $this->assertSame([], $this->flags(['gross_pay' => '12500.00', 'previous_gross' => '0.00']));
    }

    public function test_missing_ids_are_listed(): void
    {
        $flags = $this->flags(['missing_ids' => ['SSS', 'TIN']]);

        $this->assertSame(['missing_ids'], $this->codes($flags));
        $this->assertSame('Missing number: SSS, TIN.', $flags[0]['message']);
        $this->assertSame('error', $flags[0]['severity']);
    }

    public function test_calculator_flags_are_passed_on_with_a_severity(): void
    {
        $flags = $this->flags(['calc_flags' => [
            ['code' => 'no_tax_bracket', 'message' => 'No tax bracket.'],
            ['code' => 'prorated', 'message' => 'Paid for 9 of 15 days.'],
            ['code' => 'rest_day_and_holiday', 'message' => 'Check double pay.'],
            ['code' => 'zero_pay', 'message' => 'No pay.'],
        ]]);

        $bySeverity = array_column($flags, 'severity', 'code');

        $this->assertSame('error', $bySeverity['no_tax_bracket']);
        $this->assertSame('info', $bySeverity['prorated']);
        $this->assertSame('warning', $bySeverity['rest_day_and_holiday']);
        $this->assertArrayNotHasKey('zero_pay', $bySeverity); // covered by zero_hours
    }
}