<?php

namespace Tests\Concerns;

use App\Models\EmployeeInformation;
use App\Models\User;

/**
 * Helpers to build users and employee records in memory (no database needed).
 */
trait MakesUsers
{
    protected function userWithRole(string $role, int $id = 1): User
    {
        return (new User())->forceFill([
            'id'         => $id,
            'first_name' => ucfirst($role),
            'last_name'  => 'Tester',
            'email'      => "{$role}{$id}@example.test",
            'user_role'  => $role,
            'status'     => User::STATUS_ACTIVE,
        ]);
    }

    protected function employeeRecord(int $id, int $userId): EmployeeInformation
    {
        return (new EmployeeInformation())->forceFill([
            'id'      => $id,
            'user_id' => $userId,
        ]);
    }

    /**
     * Every real role plus one made-up role, so a policy that forgets to
     * fail closed for unknown roles is caught.
     *
     * @return array<int, string>
     */
    protected function rolesUnderTest(): array
    {
        return [...User::ROLES, 'unknown_role'];
    }

    /**
     * Asserts the check returns true for the listed roles and false for every other role.
     * A role added to User::ROLES later is automatically expected to be DENIED
     * until it is added to the allowed list on purpose.
     *
     * @param  array<int, string>  $allowed
     */
    protected function assertOnlyTheseRoles(array $allowed, callable $check, string $what): void
    {
        foreach ($this->rolesUnderTest() as $index => $role) {
            $user     = $this->userWithRole($role, 1000 + $index);
            $expected = in_array($role, $allowed, true);

            $this->assertSame(
                $expected,
                (bool) $check($user),
                sprintf(
                    '%s: role "%s" should be %s.',
                    $what,
                    $role,
                    $expected ? 'ALLOWED' : 'DENIED'
                )
            );
        }
    }
}