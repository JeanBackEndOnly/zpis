<?php

namespace Tests\Unit\Policies;

use App\Models\Deduction;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Policies\DeductionPolicy;
use App\Policies\PayrollDetailPolicy;
use App\Policies\PayrollPeriodPolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** The payroll role matrix. In memory, no database. */
class PayrollPoliciesTest extends TestCase
{
    use MakesUsers;

    private PayrollPeriodPolicy $periods;
    private PayrollDetailPolicy $details;
    private DeductionPolicy $deductions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->periods    = new PayrollPeriodPolicy();
        $this->details    = new PayrollDetailPolicy();
        $this->deductions = new DeductionPolicy();
    }

    private function period(string $status = PayrollPeriod::STATUS_OPEN, ?int $createdBy = null, ?int $submittedBy = null): PayrollPeriod
    {
        return (new PayrollPeriod())->forceFill([
            'id'           => 1,
            'status'       => $status,
            'created_by'   => $createdBy,
            'submitted_by' => $submittedBy,
        ]);
    }

    public function test_only_payroll_and_admin_can_see_periods_and_results(): void
    {
        $both = [User::ROLE_PAYROLL, User::ROLE_ADMIN];

        $this->assertOnlyTheseRoles($both, fn (User $u) => $this->periods->viewAny($u), 'period viewAny');
        $this->assertOnlyTheseRoles($both, fn (User $u) => $this->periods->view($u, $this->period()), 'period view');
        $this->assertOnlyTheseRoles($both, fn (User $u) => $this->periods->viewReports($u), 'viewReports');
        $this->assertOnlyTheseRoles($both, fn (User $u) => $this->details->viewAny($u), 'detail viewAny');
        $this->assertOnlyTheseRoles($both, fn (User $u) => $this->details->view($u, new PayrollDetail()), 'detail view');
    }

    public function test_only_payroll_prepares_the_run(): void
    {
        $payroll = [User::ROLE_PAYROLL];
        $period  = $this->period();

        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->periods->create($u), 'create');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->periods->open($u, $period), 'open');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->periods->compute($u, $period), 'compute');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->periods->submit($u, $period), 'submit');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->periods->close($u, $period), 'close');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->details->update($u, new PayrollDetail()), 'detail update');
        $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->details->hold($u, new PayrollDetail()), 'hold');
    }

    public function test_only_admin_approves_rejects_and_releases(): void
    {
        $period = $this->period(PayrollPeriod::STATUS_UNDER_REVIEW, 5, 5); // prepared by user 5, not an admin

        foreach (['approve', 'reject', 'release'] as $ability) {
            $this->assertOnlyTheseRoles(
                [User::ROLE_ADMIN],
                fn (User $u) => $this->periods->{$ability}($u, $period),
                $ability
            );
        }
    }

    public function test_the_person_who_prepared_the_run_cannot_approve_it(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 5);

        // Submitted by this very user
        $this->assertFalse($this->periods->approve($admin, $this->period('Under Review', null, 5)));
        $this->assertFalse($this->periods->reject($admin, $this->period('Under Review', null, 5)));
        $this->assertFalse($this->periods->release($admin, $this->period('Approved', null, 5)));

        // Created by this very user
        $this->assertFalse($this->periods->approve($admin, $this->period('Under Review', 5, null)));

        // A different admin may
        $other = $this->userWithRole(User::ROLE_ADMIN, 6);
        $this->assertTrue($this->periods->approve($other, $this->period('Under Review', 5, 5)));
    }

    public function test_only_admin_can_reopen_a_released_period(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN],
            fn (User $u) => $this->periods->reopen($u, $this->period(PayrollPeriod::STATUS_RELEASED)),
            'reopen'
        );
    }

    public function test_dates_can_only_change_before_the_run_is_computed(): void
    {
        $payroll = $this->userWithRole(User::ROLE_PAYROLL, 20);

        foreach (PayrollPeriod::STATUSES as $status) {
            $expected = in_array($status, ['Draft', 'Open'], true);

            $this->assertSame($expected, $this->periods->update($payroll, $this->period($status)), "update while {$status}");
        }

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => $this->periods->update($u, $this->period(PayrollPeriod::STATUS_DRAFT)),
            'update a draft'
        );
    }

    public function test_only_a_draft_can_be_deleted_and_only_by_payroll(): void
    {
        $payroll = $this->userWithRole(User::ROLE_PAYROLL, 20);

        foreach (PayrollPeriod::STATUSES as $status) {
            $this->assertSame(
                $status === 'Draft',
                $this->periods->delete($payroll, $this->period($status)),
                "delete while {$status}"
            );
        }

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => $this->periods->delete($u, $this->period(PayrollPeriod::STATUS_DRAFT)),
            'delete a draft'
        );
    }

    public function test_deductions_belong_to_payroll_only(): void
    {
        $payroll    = [User::ROLE_PAYROLL];
        $deduction  = new Deduction();

        foreach (['viewAny' => [], 'create' => []] as $ability => $args) {
            $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->deductions->{$ability}($u), $ability);
        }

        foreach (['view', 'update', 'pause', 'cancel'] as $ability) {
            $this->assertOnlyTheseRoles($payroll, fn (User $u) => $this->deductions->{$ability}($u, $deduction), $ability);
        }
    }

    public function test_results_and_deductions_are_never_deleted(): void
    {
        foreach ($this->rolesUnderTest() as $index => $role) {
            $user = $this->userWithRole($role, 300 + $index);

            $this->assertFalse($this->details->delete($user, new PayrollDetail()), "{$role} must not delete a payroll result.");
            $this->assertFalse($this->deductions->delete($user, new Deduction()), "{$role} must not delete a deduction.");
        }
    }
}