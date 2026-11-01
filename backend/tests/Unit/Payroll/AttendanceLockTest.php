<?php

namespace Tests\Unit\Payroll;

use App\Models\Attendance;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Policies\AttendancePolicy;
use App\Services\Payroll\AttendanceLock;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** The attendance lock (step H3), with no database. */
class AttendanceLockTest extends TestCase
{
    use MakesUsers;

    public function test_the_message_names_the_period_and_its_status(): void
    {
        $period = (new PayrollPeriod())->forceFill([
            'period_start' => '2026-10-01',
            'period_end'   => '2026-10-15',
            'status'       => PayrollPeriod::STATUS_APPROVED,
        ]);

        $message = AttendanceLock::message($period);

        $this->assertStringContainsString('Oct 1 to Oct 15, 2026', $message);
        $this->assertStringContainsString('already approved', $message);
        $this->assertStringContainsString('adjustment in the next period', $message);
    }

    public function test_only_hr_edits_and_only_admin_overrides(): void
    {
        $policy = new AttendancePolicy();
        $row    = new Attendance();

        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->update($u, $row), 'attendance edit');
        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $policy->override($u, $row), 'attendance override');
    }

    public function test_the_locked_statuses_are_approved_released_and_closed(): void
    {
        $this->assertSame(
            [PayrollPeriod::STATUS_APPROVED, PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED],
            PayrollPeriod::LOCKED_STATUSES
        );
    }
}