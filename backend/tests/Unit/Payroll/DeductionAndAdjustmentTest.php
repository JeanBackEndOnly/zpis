<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Services\Payroll\AdjustmentService;
use App\Services\Payroll\DeductionService;
use Tests\TestCase;

/** Deductions, loans and adjustments (step P4): the money rules, with no database. */
class DeductionAndAdjustmentTest extends TestCase
{
    public function test_an_installment_is_the_total_divided_and_rounded_up_to_the_cent(): void
    {
        $this->assertSame('1000.00', DeductionService::installmentAmount('10000.00', 10));
        $this->assertSame('3333.34', DeductionService::installmentAmount('10000.00', 3)); // 3333.333... up
        $this->assertSame('500.00', DeductionService::installmentAmount('500.00', 1));
    }

    public function test_the_last_installment_is_capped_at_the_balance(): void
    {
        $this->assertSame('1000.00', DeductionService::nextInstallment('1000.00', '5000.00', true));
        $this->assertSame('250.00', DeductionService::nextInstallment('1000.00', '250.00', true));
        $this->assertSame('1000.00', DeductionService::nextInstallment('1000.00', '0.00', false)); // no balance: same every period
    }

    public function test_the_schedule_ends_exactly_at_zero(): void
    {
        $schedule = DeductionService::schedule('10000.00', '3333.34');

        $this->assertCount(3, $schedule);
        $this->assertSame(['no' => 1, 'amount' => '3333.34', 'balance_after' => '6666.66'], $schedule[0]);
        $this->assertSame(['no' => 3, 'amount' => '3333.32', 'balance_after' => '0.00'], $schedule[2]);
        $this->assertSame([], DeductionService::schedule('0.00', '100.00'));
    }

    public function test_a_reversal_has_the_opposite_sign(): void
    {
        $this->assertSame('-500.00', AdjustmentService::negate('500.00'));
        $this->assertSame('500.00', AdjustmentService::negate('-500.00'));
        $this->assertSame('-1234.50', AdjustmentService::negate(1234.5));
    }

    public function test_adjustments_can_only_change_while_the_period_is_draft_open_or_computed(): void
    {
        $status = fn (string $s) => (new PayrollPeriod())->forceFill(['status' => $s]);

        foreach ([PayrollPeriod::STATUS_DRAFT, PayrollPeriod::STATUS_OPEN, PayrollPeriod::STATUS_COMPUTED] as $s) {
            $this->assertTrue(AdjustmentService::periodIsEditable($status($s)), $s);
        }

        foreach ([PayrollPeriod::STATUS_UNDER_REVIEW, PayrollPeriod::STATUS_APPROVED, PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED] as $s) {
            $this->assertFalse(AdjustmentService::periodIsEditable($status($s)), $s);
        }
    }
}