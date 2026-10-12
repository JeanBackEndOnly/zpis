<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class UserModelSecurityTest extends TestCase
{
    use MakesUsers;

    public function test_secrets_are_hidden_from_json(): void
    {
        $hidden = (new User())->getHidden();

        foreach (['password', 'remember_token', 'fingerprint_template', 'face_descriptor'] as $field) {
            $this->assertContains($field, $hidden, "{$field} must be hidden.");
        }
    }

    public function test_secrets_never_appear_in_the_array_form(): void
    {
        $user = new User();
        $user->setRawAttributes([
            'id'                   => 1,
            'first_name'           => 'Ana',
            'last_name'            => 'Cruz',
            'email'                => 'ana@example.test',
            'user_role'            => User::ROLE_EMPLOYEE,
            'status'               => User::STATUS_ACTIVE,
            'password'             => 'hashed-secret',
            'remember_token'       => 'remember-secret',
            'fingerprint_template' => 'fingerprint-secret',
            'face_descriptor'      => 'face-secret',
        ]);

        $array = $user->toArray();

        foreach (['password', 'remember_token', 'fingerprint_template', 'face_descriptor'] as $field) {
            $this->assertArrayNotHasKey($field, $array);
        }

        $json = $user->toJson();

        foreach (['hashed-secret', 'remember-secret', 'fingerprint-secret', 'face-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function test_roles_are_exactly_the_five_known_roles(): void
    {
        $this->assertEqualsCanonicalizing(
            ['admin', 'hr', 'payroll', 'head', 'employee'],
            User::ROLES
        );
    }

    public function test_role_helpers_match_only_their_own_role(): void
    {
        $map = [
            User::ROLE_ADMIN    => 'isAdmin',
            User::ROLE_HR       => 'isHr',
            User::ROLE_PAYROLL  => 'isPayroll',
            User::ROLE_HEAD     => 'isHead',
            User::ROLE_EMPLOYEE => 'isEmployee',
        ];

        foreach ($map as $role => $method) {
            $user = $this->userWithRole($role);

            foreach ($map as $otherRole => $otherMethod) {
                $this->assertSame(
                    $role === $otherRole,
                    $user->{$otherMethod}(),
                    "A {$role} user: {$otherMethod}() should be " . ($role === $otherRole ? 'true' : 'false')
                );
            }
        }
    }

    public function test_has_role_is_strict_and_fails_closed(): void
    {
        $admin = $this->userWithRole(User::ROLE_ADMIN);

        $this->assertTrue($admin->hasRole(User::ROLE_ADMIN));
        $this->assertTrue($admin->hasRole(User::ROLE_HR, User::ROLE_ADMIN));
        $this->assertFalse($admin->hasRole(User::ROLE_HR));
        $this->assertFalse($admin->hasRole('ADMIN'), 'Role names are case sensitive.');
        $this->assertFalse($this->userWithRole('unknown_role')->hasRole(...User::ROLES));
    }

    public function test_only_active_accounts_count_as_active(): void
    {
        $user = $this->userWithRole(User::ROLE_EMPLOYEE);

        $this->assertTrue($user->isActive());

        $user->status = User::STATUS_DEACTIVATED;
        $this->assertFalse($user->isActive());
        $this->assertTrue($user->isDeactivated());

        $user->status = User::STATUS_INACTIVE;
        $this->assertFalse($user->isActive());
        $this->assertTrue($user->isInactive());
    }
}