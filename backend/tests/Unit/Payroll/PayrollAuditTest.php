<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

/** No database: the checks that stop a bad audit write all run before anything is saved. */
class PayrollAuditTest extends TestCase
{
    public function test_the_module_is_payroll(): void
    {
        $this->assertSame('payroll', PayrollAudit::MODULE);
    }

    public function test_every_action_is_unique(): void
    {
        $this->assertSame(count(PayrollAudit::ACTIONS), count(array_unique(PayrollAudit::ACTIONS)));
    }

    public function test_reason_and_override_lists_only_use_real_actions(): void
    {
        foreach (PayrollAudit::REASON_REQUIRED as $action) {
            $this->assertContains($action, PayrollAudit::ACTIONS);
        }

        foreach (PayrollAudit::OVERRIDE_ACTIONS as $action) {
            $this->assertContains($action, PayrollAudit::ACTIONS);
        }
    }

    public function test_every_action_in_the_payroll_plan_can_be_logged(): void
    {
        // rate change, adjustment, deduction, compute, recompute, submit, approve, release, reopen,
        // payslip reprint, export, setting or table change
        foreach ([
            PayrollAudit::RATE_CHANGED, PayrollAudit::ADJUSTMENT_ADDED, PayrollAudit::DEDUCTION_ADDED,
            PayrollAudit::COMPUTED, PayrollAudit::RECOMPUTED, PayrollAudit::SUBMITTED, PayrollAudit::APPROVED,
            PayrollAudit::RELEASED, PayrollAudit::REOPENED, PayrollAudit::PAYSLIP_REPRINTED,
            PayrollAudit::EXPORTED, PayrollAudit::SETTING_CHANGED, PayrollAudit::TABLE_CHANGED,
        ] as $action) {
            $this->assertContains($action, PayrollAudit::ACTIONS);
        }
    }

    public function test_an_unknown_action_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PayrollAudit::record(Request::create('/x'), 'made_up_action', new PayrollPeriod());
    }

    public function test_reopening_without_a_reason_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PayrollAudit::record(Request::create('/x'), PayrollAudit::REOPENED, new PayrollPeriod());
    }

    public function test_a_blank_reason_counts_as_missing(): void
    {
        foreach (PayrollAudit::REASON_REQUIRED as $action) {
            try {
                PayrollAudit::record(Request::create('/x'), $action, new PayrollPeriod(), null, null, '   ');
                $this->fail("{$action} must need a real reason.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_secrets_and_government_ids_are_masked(): void
    {
        $masked = PayrollAudit::mask([
            'basic_salary'   => '25000.00',
            'account_number' => '1234567890',
            'sss_number'     => '33-1234567-8',
            'tin_number'     => '123-456-789',
            'nested'         => ['bank_account' => '999', 'amount' => 5],
        ]);

        $this->assertSame('25000.00', $masked['basic_salary']);
        $this->assertSame('[hidden]', $masked['account_number']);
        $this->assertSame('[hidden]', $masked['sss_number']);
        $this->assertSame('[hidden]', $masked['tin_number']);
        $this->assertSame('[hidden]', $masked['nested']['bank_account']);
        $this->assertSame(5, $masked['nested']['amount']);
    }

    public function test_long_text_is_shortened_and_null_stays_null(): void
    {
        $masked = PayrollAudit::mask(['note' => str_repeat('a', 900)]);

        $this->assertLessThanOrEqual(503, strlen($masked['note']));
        $this->assertNull(PayrollAudit::mask(null));
    }
}