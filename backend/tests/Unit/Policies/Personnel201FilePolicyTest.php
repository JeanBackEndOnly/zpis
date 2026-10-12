<?php

namespace Tests\Unit\Policies;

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

    private function file(bool $protected): Personnel201File
    {
        return (new Personnel201File())->forceFill(['is_protected' => $protected]);
    }

    public function test_admin_and_hr_keep_the_201_files(): void
    {
        $file    = $this->file(false);
        $allowed = [User::ROLE_ADMIN, User::ROLE_HR];

        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->manage($u), 'manage');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->viewAny($u), 'viewAny');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->view($u, $file), 'view');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->create($u), 'create');
        $this->assertOnlyTheseRoles($allowed, fn (User $u) => $this->policy->update($u, $file), 'update');
    }

    public function test_admin_and_hr_can_remove_an_unprotected_document(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $this->policy->delete($u, $this->file(false)),
            'delete of an unprotected document'
        );
    }

    public function test_only_admin_can_remove_a_protected_document(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN],
            fn (User $u) => $this->policy->delete($u, $this->file(true)),
            'delete of a protected document'
        );
    }

    public function test_only_admin_can_permanently_purge(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN],
            fn (User $u) => $this->policy->purge($u, $this->file(false)),
            'purge'
        );
    }

    public function test_only_a_head_can_add_to_their_own_201_file(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_HEAD],
            fn (User $u) => $this->policy->createOwn($u),
            'createOwn'
        );
    }

    public function test_admin_hr_payroll_and_unknown_roles_have_no_my_201_file_access(): void
    {
        $file = $this->file(false);

        foreach ([User::ROLE_ADMIN, User::ROLE_HR, User::ROLE_PAYROLL, 'unknown_role'] as $index => $role) {
            $this->assertFalse(
                $this->policy->viewOwn($this->userWithRole($role, 10 + $index), $file),
                "{$role} must not use the My 201 File access."
            );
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

    public function test_the_storage_path_is_never_sent_to_clients(): void
    {
        $this->assertContains('file', (new Personnel201File())->getHidden());
    }
}