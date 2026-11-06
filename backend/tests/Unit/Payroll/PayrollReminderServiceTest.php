<?php

namespace Tests\Unit\Payroll;

use App\Services\Payroll\PayrollReminderService;
use Tests\TestCase;

/** Payroll step X2: when a reminder is due and what it says. No database. */
class PayrollReminderServiceTest extends TestCase
{
    public function test_a_reminder_is_due_in_the_days_before_the_last_day_and_on_it(): void
    {
        $this->assertSame('soon', PayrollReminderService::cutoffStage('2026-11-13', '2026-11-15', 2));
        $this->assertSame('soon', PayrollReminderService::cutoffStage('2026-11-14', '2026-11-15', 2));
        $this->assertSame('today', PayrollReminderService::cutoffStage('2026-11-15', '2026-11-15', 2));
    }

    public function test_no_reminder_too_early_or_after_the_cut_off(): void
    {
        $this->assertNull(PayrollReminderService::cutoffStage('2026-11-12', '2026-11-15', 2));
        $this->assertNull(PayrollReminderService::cutoffStage('2026-11-16', '2026-11-15', 2));
    }

    public function test_zero_days_before_means_only_the_last_day(): void
    {
        $this->assertNull(PayrollReminderService::cutoffStage('2026-11-14', '2026-11-15', 0));
        $this->assertSame('today', PayrollReminderService::cutoffStage('2026-11-15', '2026-11-15', 0));
    }

    public function test_days_are_counted_across_a_month_end(): void
    {
        $this->assertSame(2, PayrollReminderService::daysUntil('2026-11-30', '2026-12-02'));
        $this->assertSame(0, PayrollReminderService::daysUntil('2026-11-30', '2026-11-30'));
        $this->assertSame(-1, PayrollReminderService::daysUntil('2026-12-01', '2026-11-30'));
        $this->assertSame('soon', PayrollReminderService::cutoffStage('2026-11-29', '2026-12-01', 2));
    }

    public function test_the_keys_tell_the_stages_and_periods_apart(): void
    {
        $this->assertSame('cutoff:7:soon', PayrollReminderService::cutoffKey(7, 'soon'));
        $this->assertNotSame(PayrollReminderService::cutoffKey(7, 'soon'), PayrollReminderService::cutoffKey(7, 'today'));
        $this->assertNotSame(PayrollReminderService::cutoffKey(7, 'soon'), PayrollReminderService::cutoffKey(8, 'soon'));
    }

    public function test_the_table_key_ignores_the_order_and_changes_with_the_tables(): void
    {
        $a = [['table' => 'tax-tables', 'message' => 'x'], ['table' => 'rate-tables', 'message' => 'y']];
        $b = [['table' => 'rate-tables', 'message' => 'y'], ['table' => 'tax-tables', 'message' => 'x']];
        $c = [['table' => 'tax-tables', 'message' => 'x']];

        $this->assertSame(
            PayrollReminderService::tablesKey('2026-11-16', '2026-11-30', $a),
            PayrollReminderService::tablesKey('2026-11-16', '2026-11-30', $b)
        );
        $this->assertNotSame(
            PayrollReminderService::tablesKey('2026-11-16', '2026-11-30', $a),
            PayrollReminderService::tablesKey('2026-11-16', '2026-11-30', $c)
        );
        $this->assertStringStartsWith('tables:2026-11-16:2026-11-30:', PayrollReminderService::tablesKey('2026-11-16', '2026-11-30', $a));
    }

    public function test_the_when_text(): void
    {
        $this->assertSame('today', PayrollReminderService::cutoffWhen('today', 0));
        $this->assertSame('tomorrow', PayrollReminderService::cutoffWhen('soon', 1));
        $this->assertSame('in 2 days', PayrollReminderService::cutoffWhen('soon', 2));
    }

    public function test_the_payroll_message(): void
    {
        $text = PayrollReminderService::cutoffMessage('Nov 1 - Nov 15, 2026', 'soon', 2, 'payroll');

        $this->assertStringContainsString('Nov 1 - Nov 15, 2026 payroll period is in 2 days.', $text);
        $this->assertStringContainsString('readiness check', $text);
    }

    public function test_the_head_message_counts_what_waits_for_an_endorsement(): void
    {
        $both = PayrollReminderService::cutoffMessage('Nov 1 - Nov 15, 2026', 'today', 0, 'head', 2, 1);
        $one  = PayrollReminderService::cutoffMessage('Nov 1 - Nov 15, 2026', 'today', 0, 'head', 0, 1);

        $this->assertStringContainsString('is today.', $both);
        $this->assertStringContainsString('2 leave requests and 1 overtime request waiting for your endorsement.', $both);
        $this->assertStringContainsString('1 overtime request waiting', $one);
        $this->assertStringNotContainsString('leave request', $one);
    }

    public function test_the_table_message_names_each_table_once(): void
    {
        $text = PayrollReminderService::tablesMessage('Nov 16 - Nov 30, 2026', [
            ['table' => 'contribution-tables', 'message' => 'SSS'],
            ['table' => 'contribution-tables', 'message' => 'PhilHealth'],
            ['table' => 'tax-tables', 'message' => 'Tax'],
        ]);

        $this->assertSame(
            'Payroll tables are not ready for Nov 16 - Nov 30, 2026: Contribution tables, Tax table. '
            . 'Load the schedules that are in force before the payroll run.',
            $text
        );
    }
}   