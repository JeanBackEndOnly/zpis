<?php

namespace Tests\Unit\Policies;

use App\Models\Announcement;
use App\Models\User;
use App\Policies\AnnouncementPolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class AnnouncementPolicyTest extends TestCase
{
    use MakesUsers;

    private AnnouncementPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new AnnouncementPolicy();
    }

    private function announcement(int $postedByEmployeeId): Announcement
    {
        return (new Announcement())->forceFill(['employee_id' => $postedByEmployeeId]);
    }

    private function userWithEmployeeRecord(string $role, int $userId, int $employeeId): User
    {
        return $this->userWithRole($role, $userId)
            ->setRelation('employee_information', $this->employeeRecord($employeeId, $userId));
    }

    public function test_everyone_can_view_announcements(): void
    {
        $announcement = $this->announcement(1);

        $this->assertOnlyTheseRoles(
            [...User::ROLES, 'unknown_role'],
            fn (User $u) => $this->policy->viewAny($u),
            'viewAny'
        );

        $this->assertOnlyTheseRoles(
            [...User::ROLES, 'unknown_role'],
            fn (User $u) => $this->policy->view($u, $announcement),
            'view'
        );
    }

    public function test_only_admin_hr_and_head_can_create(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR, User::ROLE_HEAD],
            fn (User $u) => $this->policy->create($u),
            'create'
        );
    }

    public function test_admin_can_update_and_delete_every_announcement(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 1);

        $this->assertTrue($this->policy->update($admin, $this->announcement(123)));
        $this->assertTrue($this->policy->delete($admin, $this->announcement(123)));
    }

    public function test_hr_and_head_can_update_and_delete_only_their_own(): void
    {
        foreach ([User::ROLE_HR, User::ROLE_HEAD] as $index => $role) {
            $user = $this->userWithEmployeeRecord($role, 10 + $index, 700 + $index);

            $this->assertTrue($this->policy->update($user, $this->announcement(700 + $index)), "{$role} updates their own.");
            $this->assertTrue($this->policy->delete($user, $this->announcement(700 + $index)), "{$role} deletes their own.");

            $this->assertFalse($this->policy->update($user, $this->announcement(999)), "{$role} must not update someone else's.");
            $this->assertFalse($this->policy->delete($user, $this->announcement(999)), "{$role} must not delete someone else's.");
        }
    }

    public function test_hr_or_head_without_an_employee_record_cannot_manage_anything(): void
    {
        foreach ([User::ROLE_HR, User::ROLE_HEAD] as $index => $role) {
            $user = $this->userWithRole($role, 20 + $index)->setRelation('employee_information', null);

            $this->assertFalse($this->policy->update($user, $this->announcement(1)));
            $this->assertFalse($this->policy->delete($user, $this->announcement(1)));
        }
    }

    public function test_payroll_employee_and_unknown_roles_cannot_update_or_delete(): void
    {
        foreach ([User::ROLE_PAYROLL, User::ROLE_EMPLOYEE, 'unknown_role'] as $index => $role) {
            $user = $this->userWithEmployeeRecord($role, 30 + $index, 800 + $index);

            // Even their own post (if one existed) must not be manageable by these roles
            $this->assertFalse($this->policy->update($user, $this->announcement(800 + $index)), "{$role} must not update.");
            $this->assertFalse($this->policy->delete($user, $this->announcement(800 + $index)), "{$role} must not delete.");
        }
    }

    public function test_only_admin_can_restore_and_nobody_can_force_delete(): void
    {
        $announcement = $this->announcement(1);

        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $this->policy->restore($u, $announcement), 'restore');
        $this->assertOnlyTheseRoles([], fn (User $u) => $this->policy->forceDelete($u, $announcement), 'forceDelete');
    }
}