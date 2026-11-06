<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll\PayrollNotifier;
use Tests\TestCase;

/** Payroll step X1: the wording and the rules of the payroll alerts. No database. */
class PayrollNotifierTest extends TestCase
{
    /** @return array<string, mixed> */
    private function readiness(): array
    {
        return [
            'ready'     => false,
            'blocking'  => 4,
            'warnings'  => 1,
            'employees' => [
                ['employee_id' => 1, 'issues' => [
                    ['code' => 'pending_leave', 'severity' => 'blocking', 'message' => 'x'],
                    ['code' => 'tin_no', 'severity' => 'blocking', 'message' => 'x'],
                    ['code' => 'edited_logs', 'severity' => 'warning', 'message' => 'x'],
                ]],
                ['employee_id' => 2, 'issues' => [
                    ['code' => 'pending_leave', 'severity' => 'blocking', 'message' => 'x'],
                    ['code' => 'missing_time_out', 'severity' => 'blocking', 'message' => 'x'],
                ]],
            ],
        ];
    }

    public function test_only_blocking_problems_are_counted_biggest_first(): void
    {
        $counts = PayrollNotifier::blockingCounts($this->readiness());

        $this->assertSame(['pending_leave' => 2, 'tin_no' => 1, 'missing_time_out' => 1], $counts);
        $this->assertArrayNotHasKey('edited_logs', $counts);
    }

    public function test_an_empty_check_has_no_counts(): void
    {
        $this->assertSame([], PayrollNotifier::blockingCounts([]));
    }

    public function test_the_summary_uses_readable_names(): void
    {
        $this->assertSame(
            'Pending leave requests: 2, Missing TIN: 1',
            PayrollNotifier::summarize(['pending_leave' => 2, 'tin_no' => 1])
        );
    }

    public function test_an_unknown_code_is_still_shown(): void
    {
        $this->assertSame('Some new rule: 3', PayrollNotifier::summarize(['some_new_rule' => 3]));
    }

    public function test_the_readiness_message_handles_one_and_many(): void
    {
        $one  = PayrollNotifier::readinessMessage('Jun 1 - Jun 15, 2026', 1, 'Missing TIN: 1');
        $many = PayrollNotifier::readinessMessage('Jun 1 - Jun 15, 2026', 3, '');

        $this->assertStringStartsWith('1 problem block payroll for Jun 1 - Jun 15, 2026.', $one);
        $this->assertStringContainsString('Missing TIN: 1.', $one);
        $this->assertStringStartsWith('3 problems block payroll', $many);
        $this->assertStringEndsWith('before computing or submitting the run.', $many);
    }

    public function test_the_readiness_key_changes_when_the_numbers_change(): void
    {
        $this->assertSame('readiness:7:4:1', PayrollNotifier::readinessKey(7, 4, 1));
        $this->assertNotSame(PayrollNotifier::readinessKey(7, 4, 1), PayrollNotifier::readinessKey(7, 3, 1));
        $this->assertNotSame(PayrollNotifier::readinessKey(7, 4, 1), PayrollNotifier::readinessKey(8, 4, 1));
    }

    public function test_the_preparers_are_not_asked_to_approve_their_own_run(): void
    {
        $admins = [
            (new User())->forceFill(['id' => 1]),
            (new User())->forceFill(['id' => 2]),
            (new User())->forceFill(['id' => 3]),
        ];

        // created by 1, submitted by 2 (nulls are ignored)
        $this->assertSame([3], PayrollNotifier::approverIds($admins, [1, 2, null]));
        $this->assertSame([1, 2, 3], PayrollNotifier::approverIds($admins, [null, null]));
        $this->assertSame([], PayrollNotifier::approverIds($admins, [1, 2, 3]));
    }

    public function test_the_period_label_is_readable(): void
    {
        $period = (new PayrollPeriod())->forceFill([
            'period_start' => '2026-06-01',
            'period_end'   => '2026-06-15',
        ]);

        $this->assertSame('Jun 1 - Jun 15, 2026', PayrollNotifier::label($period));
    }
}