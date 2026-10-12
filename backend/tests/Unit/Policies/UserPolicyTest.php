<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Policies\UserPolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use MakesUsers;

    private UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new UserPolicy();
    }

    public function test_only_admin_and_hr_can_list_accounts(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $this->policy->viewAny($u),
            'UserPolicy::viewAny'
        );
    }

    public function test_only_admin_and_hr_can_create_accounts(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $this->policy->create($u),
            'UserPolicy::create'
        );
    }

    public function test_admin_can_view_and_update_every_kind_of_account(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN, 1);

        foreach (User::ROLES as $index => $role) {
            $target = $this->userWithRole($role, 50 + $index);

            $this->assertTrue($this->policy->view($admin, $target), "Admin must view a {$role} account.");
            $this->assertTrue($this->policy->update($admin, $target), "Admin must update a {$role} account.");
        }
    }

    public function test_hr_can_only_manage_employee_head_and_payroll_accounts(): void
    {
        $hr      = $this->userWithRole(User::ROLE_HR, 1);
        $allowed = [User::ROLE_EMPLOYEE, User::ROLE_HEAD, User::ROLE_PAYROLL];

        foreach (User::ROLES as $index => $role) {
            $target   = $this->userWithRole($role, 50 + $index);
            $expected = in_array($role, $allowed, true);

            $this->assertSame($expected, $this->policy->view($hr, $target), "HR view of a {$role} account.");
            $this->assertSame($expected, $this->policy->update($hr, $target), "HR update of a {$role} account.");
        }
    }

    public function test_hr_can_never_touch_admin_or_other_hr_accounts(): void
    {
        $hr = $this->userWithRole(User::ROLE_HR, 1);

        $this->assertFalse($this->policy->view($hr, $this->userWithRole(User::ROLE_ADMIN, 2)));
        $this->assertFalse($this->policy->update($hr, $this->userWithRole(User::ROLE_ADMIN, 2)));
        $this->assertFalse($this->policy->view($hr, $this->userWithRole(User::ROLE_HR, 3)));
        $this->assertFalse($this->policy->update($hr, $this->userWithRole(User::ROLE_HR, 3)));
    }

    public function test_other_roles_cannot_view_or_update_any_account(): void
    {
        foreach ([User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL, 'unknown_role'] as $roleIndex => $actorRole) {
            $actor = $this->userWithRole($actorRole, 1 + $roleIndex);

            foreach (User::ROLES as $index => $targetRole) {
                $target = $this->userWithRole($targetRole, 50 + $index);

                $this->assertFalse($this->policy->view($actor, $target), "{$actorRole} must not view a {$targetRole} account.");
                $this->assertFalse($this->policy->update($actor, $target), "{$actorRole} must not update a {$targetRole} account.");
            }
        }
    }

    public function test_only_admin_can_archive_and_never_their_own_account(): void
    {
        $admin      = $this->userWithRole(User::ROLE_ADMIN, 1);
        $otherAdmin = $this->userWithRole(User::ROLE_ADMIN, 2);
        $sameAdmin  = $this->userWithRole(User::ROLE_ADMIN, 1);

        $this->assertTrue($this->policy->archive($admin, $otherAdmin));
        $this->assertTrue($this->policy->archive($admin, $this->userWithRole(User::ROLE_EMPLOYEE, 3)));
        $this->assertFalse($this->policy->archive($admin, $admin), 'Admin must not archive themselves.');
        $this->assertFalse($this->policy->archive($admin, $sameAdmin), 'Admin must not archive themselves (same id).');

        foreach ([User::ROLE_HR, User::ROLE_HEAD, User::ROLE_PAYROLL, User::ROLE_EMPLOYEE, 'unknown_role'] as $index => $role) {
            $actor = $this->userWithRole($role, 10 + $index);

            $this->assertFalse(
                $this->policy->archive($actor, $this->userWithRole(User::ROLE_EMPLOYEE, 99)),
                "{$role} must not archive accounts."
            );
        }
    }

    public function test_hr_manageable_roles_never_include_admin_or_hr(): void
    {
        $this->assertNotContains(User::ROLE_ADMIN, User::HR_MANAGEABLE_ROLES);
        $this->assertNotContains(User::ROLE_HR, User::HR_MANAGEABLE_ROLES);
        $this->assertEqualsCanonicalizing(
            [User::ROLE_EMPLOYEE, User::ROLE_HEAD, User::ROLE_PAYROLL],
            User::HR_MANAGEABLE_ROLES
        );
    }
}