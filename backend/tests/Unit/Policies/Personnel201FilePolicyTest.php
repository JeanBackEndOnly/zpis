<?php

namespace Tests\Unit\Policies;

use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Models\User;
use App\Policies\Personnel201FilePolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class Personnel201FilePolicyTest extends TestCase
{
    use MakesUsers;

    private Personnel201FilePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new Personnel201FilePolicy();
    }

    /** An employee record owned by a user with the given role (in memory, no database). */
    private function employeeOf(string $ownerRole, int $ownerId = 500): EmployeeInformation
    {
        $employee = $this->employeeRecord(77, $ownerId);
        $employee->setRelation('user', $this->userWithRole($ownerRole, $ownerId));

        return $employee;
    }

    private function file(string $type = 'certification', string $ownerRole = User::ROLE_EMPLOYEE, int $ownerId = 500, ?int $replacedBy = null): Personnel201File
    {
        $file = (new Personnel201File())->forceFill([
            'file_type'      => $type,
            'is_protected'   => Personnel201File::isProtectedType($type),
            'replaced_by_id' => $replacedBy,
        ]);
        $file->setRelation('employee_information', $this->employeeOf($ownerRole, $ownerId));

        return $file;
    }

    public function test_admin_and_hr_keep_the_201_files(): void
    {
        $file    = $this->file();
        $allowed = [User::ROLE_ADMIN, User::ROLE_HR];

        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->manage($u), 'manage');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->viewAny($u), 'viewAny');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->view($u, $file), 'view');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->create($u), 'create');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->update($u, $file), 'update');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->manageEmployee($u, $this->employeeOf(User::ROLE_EMPLOYEE)), 'manageEmployee');
    }

    public function test_hr_can_manage_employee_head_and_payroll_files_but_not_the_admins(): void
    {
        $hr = $this->userWithRole(User::ROLE_HR, 1);

        foreach ([User::ROLE_EMPLOYEE, User::ROLE_HEAD, User::ROLE_PAYROLL] as $role) {
            $this->assertTrue($this->policy->manageEmployee($hr, $this->employeeOf($role)), "HR must manage {$role} files.");
            $this->assertTrue($this->policy->update($hr, $this->file('employment_contract', $role)), "HR must edit {$role} contracts.");
            $this->assertTrue($this->policy->delete($hr, $this->file('prescreening_requirements', $role)), "HR must remove {$role} government IDs.");
        }

        $this->assertFalse($this->policy->manageEmployee($hr, $this->employeeOf(User::ROLE_ADMIN)));
        $this->assertFalse($this->policy->view($hr, $this->file('certification', User::ROLE_ADMIN)));
        $this->assertFalse($this->policy->update($hr, $this->file('certification', User::ROLE_ADMIN)));
        $this->assertFalse($this->policy->delete($hr, $this->file('certification', User::ROLE_ADMIN)));

        // HR's own 201 file
        $this->assertTrue($this->policy->manageEmployee($hr, $this->employeeOf(User::ROLE_HR, 1)));
    }

    public function test_admin_and_hr_can_remove_protected_and_unprotected_documents(): void
    {
        foreach (['certification', 'employment_contract'] as $type) {
            $this->assertOnlyTheseRoles(
                [User::ROLE_ADMIN, User::ROLE_HR],
                fn (User $u) => $this->policy->delete($u, $this->file($type)),
                "delete of {$type}"
            );
        }
    }

    public function test_only_admin_can_permanently_purge(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN],
            fn (User $u) => $this->policy->purge($u, $this->file()),
            'purge'
        );
    }

    // Payroll staff are normal employees, so they have a My 201 File too (payroll step F1)
    public function test_head_employee_and_payroll_can_add_to_their_own_201_file(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL],
            fn (User $u) => $this->policy->createOwn($u),
            'createOwn'
        );
    }

    public function test_head_employee_and_payroll_can_change_only_their_own_editable_document_types(): void
    {
        foreach (Personnel201File::OWN_EDITABLE_TYPES as $type) {
            foreach ([User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL] as $role) {
                $user = $this->userWithRole($role, 500);
                $file = $this->file($type, $role, 500);

                $this->assertTrue($this->policy->updateOwn($user, $file), "{$role} must edit own {$type}.");
                $this->assertTrue($this->policy->deleteOwn($user, $file), "{$role} must remove own {$type}.");
            }
        }
    }

    public function test_contracts_and_government_ids_are_locked_for_head_employee_and_payroll(): void
    {
        foreach (['employment_contract', 'prescreening_requirements', 'communication', 'license_eligibility'] as $type) {
            foreach ([User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL] as $role) {
                $user = $this->userWithRole($role, 500);
                $file = $this->file($type, $role, 500);

                $this->assertFalse($this->policy->updateOwn($user, $file), "{$role} must not edit own {$type}.");
                $this->assertFalse($this->policy->deleteOwn($user, $file), "{$role} must not remove own {$type}.");
                $this->assertTrue($this->policy->viewOwn($user, $file), "{$role} must still view own {$type}.");
            }
        }
    }

    public function test_head_employee_and_payroll_cannot_touch_someone_elses_document_or_an_old_version(): void
    {
        foreach ([User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL] as $role) {
            $user = $this->userWithRole($role, 500);

            $this->assertFalse($this->policy->viewOwn($user, $this->file('certification', User::ROLE_EMPLOYEE, 999)), "{$role} must not view another's file.");
            $this->assertFalse($this->policy->updateOwn($user, $this->file('certification', User::ROLE_EMPLOYEE, 999)), "{$role} must not edit another's file.");
            $this->assertFalse($this->policy->deleteOwn($user, $this->file('certification', User::ROLE_EMPLOYEE, 999)), "{$role} must not remove another's file.");

            // an older version (already replaced) is history
            $this->assertFalse($this->policy->updateOwn($user, $this->file('certification', $role, 500, 12)));
        }
    }

    public function test_admin_hr_and_unknown_roles_have_no_my_201_file_access(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_HR, 'unknown_role'] as $role) {
            $user = $this->userWithRole($role, 500);
            $file = $this->file('certification', $role, 500);

            $this->assertFalse($this->policy->viewOwn($user, $file), "{$role} must not use the My 201 File access.");
            $this->assertFalse($this->policy->updateOwn($user, $file), "{$role} must not use the My 201 File edit.");
            $this->assertFalse($this->policy->deleteOwn($user, $file), "{$role} must not use the My 201 File remove.");
        }
    }

    public function test_protected_document_types_stay_protected(): void
    {
        $this->assertEqualsCanonicalizing(
            ['employment_contract', 'academic_credentials', 'prescreening_requirements', 'medical_certificate'],
            Personnel201File::PROTECTED_TYPES
        );

        foreach (Personnel201File::PROTECTED_TYPES as $type) {
            $this->assertTrue(Personnel201File::isProtectedType($type));
        }

        $this->assertFalse(Personnel201File::isProtectedType('some_other_document'));
        $this->assertFalse(Personnel201File::isProtectedType(null));
    }

    public function test_own_editable_types_never_include_contracts_or_government_ids(): void
    {
        $this->assertEqualsCanonicalizing(
            ['certification', 'training_certificates', 'academic_credentials', 'medical_certificate'],
            Personnel201File::OWN_EDITABLE_TYPES
        );

        $this->assertFalse(Personnel201File::isOwnEditableType('employment_contract'));
        $this->assertFalse(Personnel201File::isOwnEditableType('prescreening_requirements'));
        $this->assertFalse(Personnel201File::isOwnEditableType(null));
    }

    public function test_the_storage_path_is_never_sent_to_clients(): void
    {
        $this->assertContains('file', (new Personnel201File())->getHidden());
    }
}