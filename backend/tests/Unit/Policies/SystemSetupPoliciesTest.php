<?php

namespace Tests\Unit\Policies;

use App\Models\Department;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use App\Policies\DepartmentPolicy;
use App\Policies\PositionPolicy;
use App\Policies\UnitSectionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Departments, unit sections and positions: Admin manages, HR can only view.
 */
class SystemSetupPoliciesTest extends TestCase
{
    use MakesUsers;

    public static function setupPolicies(): array
    {
        return [
            'department'   => [DepartmentPolicy::class, Department::class],
            'unit section' => [UnitSectionPolicy::class, UnitSection::class],
            'position'     => [PositionPolicy::class, Position::class],
        ];
    }

    #[DataProvider('setupPolicies')]
    public function test_admin_and_hr_can_view(string $policyClass, string $modelClass): void
    {
        $policy = new $policyClass();
        $model  = new $modelClass();

        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $policy->viewAny($u),
            "{$policyClass}::viewAny"
        );

        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_HR],
            fn (User $u) => $policy->view($u, $model),
            "{$policyClass}::view"
        );
    }

    #[DataProvider('setupPolicies')]
    public function test_only_admin_can_create_update_archive_and_restore(string $policyClass, string $modelClass): void
    {
        $policy = new $policyClass();
        $model  = new $modelClass();

        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $policy->create($u), "{$policyClass}::create");
        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $policy->update($u, $model), "{$policyClass}::update");
        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $policy->delete($u, $model), "{$policyClass}::delete");
        $this->assertOnlyTheseRoles([User::ROLE_ADMIN], fn (User $u) => $policy->restore($u, $model), "{$policyClass}::restore");
    }

    #[DataProvider('setupPolicies')]
    public function test_nobody_can_permanently_delete(string $policyClass, string $modelClass): void
    {
        $policy = new $policyClass();
        $model  = new $modelClass();

        $this->assertOnlyTheseRoles([], fn (User $u) => $policy->forceDelete($u, $model), "{$policyClass}::forceDelete");
    }
}