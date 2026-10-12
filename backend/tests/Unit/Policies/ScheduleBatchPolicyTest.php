<?php

namespace Tests\Unit\Policies;

use App\Models\ScheduleBatch;
use App\Models\User;
use App\Policies\ScheduleBatchPolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class ScheduleBatchPolicyTest extends TestCase
{
    use MakesUsers;

    private ScheduleBatchPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new ScheduleBatchPolicy();
    }

    private function batch(string $status, User $creator): ScheduleBatch
    {
        return (new ScheduleBatch())
            ->forceFill(['status' => $status, 'created_by' => $creator->id])
            ->setRelation('creator', $creator);
    }

    public function test_only_admin_and_hr_can_list_every_request(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $this->policy->viewAny($u),
            'ScheduleBatchPolicy::viewAny'
        );
    }

    public function test_only_head_and_admin_can_create_schedule_requests(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_HEAD, User::ROLE_ADMIN],
            fn (User $u) => $this->policy->create($u),
            'ScheduleBatchPolicy::create'
        );
    }

    public function test_view_is_admin_hr_or_the_head_who_created_it(): void
    {
        $head  = $this->userWithRole(User::ROLE_HEAD, 10);
        $batch = $this->batch(ScheduleBatch::STATUS_DRAFT, $head);

        $this->assertTrue($this->policy->view($this->userWithRole(User::ROLE_ADMIN, 1), $batch));
        $this->assertTrue($this->policy->view($this->userWithRole(User::ROLE_HR, 2), $batch));
        $this->assertTrue($this->policy->view($head, $batch), 'The creator sees their own request.');

        $this->assertFalse($this->policy->view($this->userWithRole(User::ROLE_HEAD, 11), $batch), 'Another head must not see it.');
        $this->assertFalse($this->policy->view($this->userWithRole(User::ROLE_EMPLOYEE, 12), $batch));
        $this->assertFalse($this->policy->view($this->userWithRole(User::ROLE_PAYROLL, 13), $batch));
        $this->assertFalse($this->policy->view($this->userWithRole('unknown_role', 14), $batch));
    }

    public function test_hr_reviews_a_head_request(): void
    {
        $head  = $this->userWithRole(User::ROLE_HEAD, 10);
        $batch = $this->batch(ScheduleBatch::STATUS_SUBMITTED, $head);

        $this->assertTrue($this->policy->review($this->userWithRole(User::ROLE_HR, 2), $batch));
    }

    public function test_admin_cannot_review_a_head_request(): void
    {
        $head  = $this->userWithRole(User::ROLE_HEAD, 10);
        $batch = $this->batch(ScheduleBatch::STATUS_SUBMITTED, $head);

        $this->assertFalse($this->policy->review($this->userWithRole(User::ROLE_ADMIN, 1), $batch));
    }

    public function test_admin_is_the_override_for_hrs_own_schedule(): void
    {
        $hr    = $this->userWithRole(User::ROLE_HR, 2);
        $batch = $this->batch(ScheduleBatch::STATUS_SUBMITTED, $hr);

        $this->assertTrue($this->policy->review($this->userWithRole(User::ROLE_ADMIN, 1), $batch));
        $this->assertFalse($this->policy->review($hr, $batch), 'HR must not review their own schedule.');
        $this->assertFalse($this->policy->review($this->userWithRole(User::ROLE_HR, 3), $batch), 'Another HR must not review HR schedules, only an admin does.');
    }

    public function test_hr_reviews_an_admins_request_but_another_admin_does_not(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 5);
        $batch = $this->batch(ScheduleBatch::STATUS_SUBMITTED, $admin);

        $this->assertTrue($this->policy->review($this->userWithRole(User::ROLE_HR, 2), $batch));
        $this->assertFalse($this->policy->review($admin, $batch), 'Nobody reviews their own request.');
        $this->assertFalse($this->policy->review($this->userWithRole(User::ROLE_ADMIN, 6), $batch));
    }

    public function test_head_payroll_and_employee_can_never_review(): void
    {
        $creator = $this->userWithRole(User::ROLE_HEAD, 10);
        $batch   = $this->batch(ScheduleBatch::STATUS_SUBMITTED, $creator);

        foreach ([User::ROLE_HEAD, User::ROLE_PAYROLL, User::ROLE_EMPLOYEE, 'unknown_role'] as $index => $role) {
            $this->assertFalse(
                $this->policy->review($this->userWithRole($role, 20 + $index), $batch),
                "{$role} must not review schedule requests."
            );
        }
    }

    public function test_only_submitted_requests_can_be_reviewed(): void
    {
        $head = $this->userWithRole(User::ROLE_HEAD, 10);

        foreach ([ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_APPROVED, ScheduleBatch::STATUS_REJECTED] as $status) {
            $batch = $this->batch($status, $head);

            foreach ($this->rolesUnderTest() as $index => $role) {
                $this->assertFalse(
                    $this->policy->review($this->userWithRole($role, 100 + $index), $batch),
                    "A {$status} request must not be reviewable by {$role}."
                );
            }
        }
    }

    public function test_creator_can_edit_only_while_draft_or_rejected(): void
    {
        $head = $this->userWithRole(User::ROLE_HEAD, 10);

        $this->assertTrue($this->policy->update($head, $this->batch(ScheduleBatch::STATUS_DRAFT, $head)));
        $this->assertTrue($this->policy->update($head, $this->batch(ScheduleBatch::STATUS_REJECTED, $head)));
        $this->assertFalse($this->policy->update($head, $this->batch(ScheduleBatch::STATUS_SUBMITTED, $head)));
        $this->assertFalse($this->policy->update($head, $this->batch(ScheduleBatch::STATUS_APPROVED, $head)));
    }

    public function test_only_the_creator_can_edit_or_discard(): void
    {
        $head  = $this->userWithRole(User::ROLE_HEAD, 10);
        $batch = $this->batch(ScheduleBatch::STATUS_DRAFT, $head);

        foreach ([
            $this->userWithRole(User::ROLE_HEAD, 11),
            $this->userWithRole(User::ROLE_HR, 2),
            $this->userWithRole(User::ROLE_ADMIN, 1),
            $this->userWithRole(User::ROLE_EMPLOYEE, 12),
            $this->userWithRole(User::ROLE_PAYROLL, 13),
        ] as $other) {
            $this->assertFalse($this->policy->update($other, $batch), "{$other->user_role} must not edit someone else's request.");
            $this->assertFalse($this->policy->delete($other, $batch), "{$other->user_role} must not discard someone else's request.");
        }
    }

    public function test_an_admin_who_heads_a_unit_can_edit_and_discard_their_own_draft(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 1);
        $batch = $this->batch(ScheduleBatch::STATUS_DRAFT, $admin);

        $this->assertTrue($this->policy->update($admin, $batch));
        $this->assertTrue($this->policy->delete($admin, $batch));
    }

    public function test_only_a_draft_can_be_discarded(): void
    {
        $head = $this->userWithRole(User::ROLE_HEAD, 10);

        $this->assertTrue($this->policy->delete($head, $this->batch(ScheduleBatch::STATUS_DRAFT, $head)));

        foreach ([ScheduleBatch::STATUS_SUBMITTED, ScheduleBatch::STATUS_APPROVED, ScheduleBatch::STATUS_REJECTED] as $status) {
            $this->assertFalse(
                $this->policy->delete($head, $this->batch($status, $head)),
                "A {$status} request must not be discarded."
            );
        }
    }

    public function test_hr_never_creates_or_edits_schedule_requests(): void
    {
        $hr = $this->userWithRole(User::ROLE_HR, 2);

        $this->assertFalse($this->policy->create($hr));
        $this->assertFalse($this->policy->update($hr, $this->batch(ScheduleBatch::STATUS_DRAFT, $hr)));
        $this->assertFalse($this->policy->delete($hr, $this->batch(ScheduleBatch::STATUS_DRAFT, $hr)));
    }
}