<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollApprovalService;
use App\Services\Payroll\PayrollNotifier;
use DomainException;
use InvalidArgumentException;
use Tests\TestCase;

/** Payroll step A4: the approval rules and the ledger lines of a release. No database. */
class PayrollApprovalServiceTest extends TestCase
{
    public function test_each_action_needs_the_right_status(): void
    {
        PayrollApprovalService::guard('approve', PayrollPeriod::STATUS_UNDER_REVIEW);
        PayrollApprovalService::guard('reject', PayrollPeriod::STATUS_UNDER_REVIEW);
        PayrollApprovalService::guard('release', PayrollPeriod::STATUS_APPROVED);
        PayrollApprovalService::guard('reopen', PayrollPeriod::STATUS_RELEASED);

        $this->assertTrue(true); // none of the four threw
    }

    public function test_wrong_statuses_are_refused_with_a_clear_message(): void
    {
        $cases = [
            ['approve', PayrollPeriod::STATUS_COMPUTED, 'Under Review'],
            ['approve', PayrollPeriod::STATUS_APPROVED, 'Under Review'],
            ['reject', PayrollPeriod::STATUS_APPROVED, 'Under Review'],
            ['release', PayrollPeriod::STATUS_UNDER_REVIEW, 'approved run'],
            ['release', PayrollPeriod::STATUS_RELEASED, 'approved run'],
            ['reopen', PayrollPeriod::STATUS_APPROVED, 'released period'],
            ['reopen', PayrollPeriod::STATUS_CLOSED, 'released period'],
        ];

        foreach ($cases as [$action, $status, $words]) {
            try {
                PayrollApprovalService::guard($action, $status);
                $this->fail("{$action} on {$status} should be refused.");
            } catch (DomainException $e) {
                $this->assertStringContainsString($words, $e->getMessage());
            }
        }
    }

    public function test_nothing_is_approved_or_released_when_everybody_is_on_hold(): void
    {
        $this->expectException(DomainException::class);
        PayrollApprovalService::guard('approve', PayrollPeriod::STATUS_UNDER_REVIEW, 0);
    }

    public function test_release_needs_somebody_to_pay(): void
    {
        $this->expectExceptionMessage('nobody to pay');
        PayrollApprovalService::guard('release', PayrollPeriod::STATUS_APPROVED, 0);
    }

    public function test_reject_and_reopen_do_not_need_included_results(): void
    {
        PayrollApprovalService::guard('reject', PayrollPeriod::STATUS_UNDER_REVIEW, 0);
        PayrollApprovalService::guard('reopen', PayrollPeriod::STATUS_RELEASED, 0);

        $this->assertTrue(true);
    }

    public function test_an_unknown_action_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayrollApprovalService::guard('delete', PayrollPeriod::STATUS_RELEASED);
    }

    public function test_ledger_lines_take_only_deductions_with_an_amount(): void
    {
        $lines = PayrollApprovalService::ledgerLines([
            ['direction' => 'earning',   'deduction_id' => null, 'amount' => '13050.00'],
            ['direction' => 'deduction', 'deduction_id' => null, 'amount' => '1000.00'],   // SSS, no ledger
            ['direction' => 'deduction', 'deduction_id' => 7,    'amount' => '500.00'],    // loan
            ['direction' => 'deduction', 'deduction_id' => 8,    'amount' => '0.00'],      // nothing fitted
            ['direction' => 'deduction', 'deduction_id' => 9,    'amount' => '100.10'],
            ['direction' => 'deduction', 'deduction_id' => 9,    'amount' => '0.20'],
            ['direction' => 'employer',  'deduction_id' => 10,   'amount' => '50.00'],
        ]);

        $this->assertSame([7 => '500.00', 9 => '100.30'], $lines);
    }

    public function test_the_notification_label_names_the_period(): void
    {
        $period = new PayrollPeriod(['period_start' => '2026-06-01', 'period_end' => '2026-06-15']);

        $this->assertSame('Jun 1 - Jun 15, 2026', PayrollNotifier::label($period));
    }
}