<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use DomainException;
use Tests\TestCase;

/** Status rules only: no database needed. */
class PayrollPeriodStatusTest extends TestCase
{
    private function periodWithStatus(string $status): PayrollPeriod
    {
        return (new PayrollPeriod())->forceFill(['status' => $status]);
    }

    public function test_a_new_period_is_a_draft(): void
    {
        $this->assertSame(PayrollPeriod::STATUS_DRAFT, (new PayrollPeriod())->status);
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $period = new PayrollPeriod(['status' => PayrollPeriod::STATUS_RELEASED]);

        $this->assertSame(PayrollPeriod::STATUS_DRAFT, $period->status);
    }

    public function test_the_normal_flow_is_allowed_step_by_step(): void
    {
        $flow = [
            PayrollPeriod::STATUS_DRAFT,
            PayrollPeriod::STATUS_OPEN,
            PayrollPeriod::STATUS_COMPUTED,
            PayrollPeriod::STATUS_UNDER_REVIEW,
            PayrollPeriod::STATUS_APPROVED,
            PayrollPeriod::STATUS_RELEASED,
            PayrollPeriod::STATUS_CLOSED,
        ];

        for ($i = 0; $i < count($flow) - 1; $i++) {
            $this->assertTrue(
                $this->periodWithStatus($flow[$i])->canTransitionTo($flow[$i + 1]),
                "{$flow[$i]} must be able to move to {$flow[$i + 1]}."
            );
        }
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $this->assertFalse($this->periodWithStatus('Draft')->canTransitionTo('Computed'));
        $this->assertFalse($this->periodWithStatus('Open')->canTransitionTo('Approved'));
        $this->assertFalse($this->periodWithStatus('Computed')->canTransitionTo('Released'));
        $this->assertFalse($this->periodWithStatus('Under Review')->canTransitionTo('Released'));
    }

    public function test_the_ways_back(): void
    {
        $this->assertTrue($this->periodWithStatus('Under Review')->canTransitionTo('Computed')); // rejected
        $this->assertTrue($this->periodWithStatus('Approved')->canTransitionTo('Under Review'));
        $this->assertTrue($this->periodWithStatus('Released')->canTransitionTo('Computed'));     // reopened
        $this->assertFalse($this->periodWithStatus('Approved')->canTransitionTo('Draft'));
    }

    public function test_closed_is_final(): void
    {
        $closed = $this->periodWithStatus('Closed');

        foreach (PayrollPeriod::STATUSES as $status) {
            $this->assertFalse($closed->canTransitionTo($status), "Closed must not move to {$status}.");
        }
    }

    public function test_staying_in_the_same_status_is_not_a_move(): void
    {
        foreach (PayrollPeriod::STATUSES as $status) {
            $this->assertFalse($this->periodWithStatus($status)->canTransitionTo($status));
        }
    }

    public function test_every_status_has_a_rule_and_only_points_to_real_statuses(): void
    {
        $this->assertEqualsCanonicalizing(PayrollPeriod::STATUSES, array_keys(PayrollPeriod::TRANSITIONS));

        foreach (PayrollPeriod::TRANSITIONS as $from => $targets) {
            foreach ($targets as $target) {
                $this->assertContains($target, PayrollPeriod::STATUSES, "{$from} points to an unknown status.");
            }
        }
    }

    public function test_an_illegal_move_throws(): void
    {
        $this->expectException(DomainException::class);

        $this->periodWithStatus('Draft')->assertCanTransitionTo('Released');
    }

    public function test_an_unknown_status_throws(): void
    {
        $this->expectException(DomainException::class);

        $this->periodWithStatus('Draft')->assertCanTransitionTo('Paid');
    }

    public function test_approved_released_and_closed_are_locked(): void
    {
        foreach (PayrollPeriod::STATUSES as $status) {
            $expected = in_array($status, ['Approved', 'Released', 'Closed'], true);

            $this->assertSame($expected, $this->periodWithStatus($status)->isLocked(), "isLocked() for {$status}");
        }
    }

    public function test_only_open_and_computed_periods_can_be_computed(): void
    {
        foreach (PayrollPeriod::STATUSES as $status) {
            $expected = in_array($status, ['Open', 'Computed'], true);

            $this->assertSame($expected, $this->periodWithStatus($status)->isComputable(), "isComputable() for {$status}");
        }
    }

    public function test_a_new_payroll_detail_is_a_draft_and_not_held(): void
    {
        $detail = new PayrollDetail();

        $this->assertSame(PayrollDetail::STATUS_DRAFT, $detail->status);
        $this->assertFalse($detail->isHeld());
    }
}