<?php

namespace Tests\Feature\Security;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Role walls: /admin, /hr, /head, /employee and /payroll areas, plus the shared Admin+HR list routes.
 * Only routes without an {id} in the URL are used, so no database is needed.
 *
 * Payroll staff are normal employees who also do payroll, so the Payroll role is ALSO allowed
 * into the /employee routes (see EmployeeMiddleware).
 */
class RoleMiddlewareTest extends TestCase
{
    use MakesUsers;

    /** Extra roles that may enter an area besides its owner. */
    private const ALSO_ALLOWED = [
        User::ROLE_EMPLOYEE => [User::ROLE_PAYROLL],
    ];

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function roleOnlyEndpoints(): array
    {
        $endpoints = [
            User::ROLE_ADMIN => [
                ['GET', 'admin/dashboard'],
                ['GET', 'admin/audit-logs'],
                ['GET', 'admin/archived-users'],
                ['POST', 'admin/departments'],
                ['POST', 'admin/unit-sections'],
                ['POST', 'admin/positions'],
                ['POST', 'admin/biometrics/identify/fingerprint'],
                ['POST', 'admin/biometrics/identify/face'],
                ['GET', 'admin/schedules'],
                ['GET', 'admin/schedule-batches'],
                ['GET', 'admin/schedule-requests'],
                ['POST', 'admin/schedule-requests'],
                ['GET', 'admin/personnel-201-files'],
                ['GET', 'admin/announcements'],
                ['POST', 'admin/announcements'],
                ['GET', 'admin/my-schedule'],
                ['GET', 'admin/employee-schedules'],
                ['GET', 'admin/account/employment'],
            ],
            User::ROLE_HR => [
                ['GET', 'hr/dashboard'],
                ['GET', 'hr/users'],
                ['POST', 'hr/users'],
                ['GET', 'hr/attendance'],
                ['GET', 'hr/schedules'],
                ['POST', 'hr/schedules'],
                ['GET', 'hr/leave-requests'],
                ['GET', 'hr/leave-details'],
                ['GET', 'hr/leave-details/review-queue'],
                ['GET', 'hr/audit-logs'],
                ['GET', 'hr/schedule-batches'],
                ['GET', 'hr/announcements'],
                ['POST', 'hr/announcements'],
                ['GET', 'hr/personnel-201-files'],
                ['GET', 'hr/employee-schedules'],
                ['POST', 'hr/employee-schedules'],
                ['GET', 'hr/my-schedule'],
                ['GET', 'hr/account/employment'],
            ],
            User::ROLE_HEAD => [
                ['GET', 'head/dashboard'],
                ['GET', 'head/leave-endorsements'],
                ['GET', 'head/overtime-endorsements'],
                ['GET', 'head/schedule-requests'],
                ['GET', 'head/schedule-requests/options'],
                ['POST', 'head/schedule-requests'],
                ['GET', 'head/my-schedule'],
                ['GET', 'head/personnel-201-file'],
                ['POST', 'head/personnel-201-file'],
                ['GET', 'head/announcements'],
            ],
            User::ROLE_EMPLOYEE => [
                ['GET', 'employee/dashboard'],
                ['GET', 'employee/my-schedule'],
                ['GET', 'employee/personnel-201-file'],
                ['PUT', 'employee/personnel-201-file'],
            ],
            User::ROLE_PAYROLL => [
                ['GET', 'payroll/access'],
            ],
        ];

        $cases = [];

        foreach ($endpoints as $ownerRole => $list) {
            foreach ($list as [$method, $uri]) {
                $cases["{$ownerRole}: {$method} /api/{$uri}"] = [$ownerRole, $method, $uri];
            }
        }

        return $cases;
    }

    #[DataProvider('roleOnlyEndpoints')]
    public function test_a_visitor_without_login_gets_401(string $ownerRole, string $method, string $uri): void
    {
        $this->json($method, "/api/{$uri}")->assertUnauthorized();
    }

    #[DataProvider('roleOnlyEndpoints')]
    public function test_every_other_role_gets_403(string $ownerRole, string $method, string $uri): void
    {
        $alsoAllowed = self::ALSO_ALLOWED[$ownerRole] ?? [];

        foreach ($this->rolesUnderTest() as $index => $role) {
            if ($role === $ownerRole || in_array($role, $alsoAllowed, true)) {
                continue;
            }

            $this->actingAs($this->userWithRole($role, 10 + $index), 'sanctum');

            $this->json($method, "/api/{$uri}")->assertForbidden();
        }
    }

    public function test_payroll_passes_its_own_wall(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 20), 'sanctum');

        $this->getJson('/api/payroll/access')
            ->assertOk()
            ->assertJsonPath('status', 1)
            ->assertJsonPath('data.role', User::ROLE_PAYROLL);
    }

    public function test_payroll_is_let_into_the_employee_area(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 21), 'sanctum');

        // The controller may fail without a database (500, caught inside it).
        // What matters here is that the role wall does not answer 403.
        $this->assertNotSame(403, $this->getJson('/api/employee/dashboard')->getStatusCode());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sharedAdminHrListEndpoints(): array
    {
        $uris = [
            'admin/users',
            'admin/departments',
            'admin/unit-sections',
            'admin/positions',
            'admin/attendance',
            'admin/leave-details',
            'admin/overtime-details',
        ];

        $cases = [];

        foreach ($uris as $uri) {
            $cases["GET /api/{$uri}"] = [$uri];
        }

        return $cases;
    }

    #[DataProvider('sharedAdminHrListEndpoints')]
    public function test_shared_admin_and_hr_lists_are_closed_to_everyone_else(string $uri): void
    {
        foreach ([User::ROLE_HEAD, User::ROLE_PAYROLL, User::ROLE_EMPLOYEE, 'unknown_role'] as $index => $role) {
            $this->actingAs($this->userWithRole($role, 10 + $index), 'sanctum');

            $this->getJson("/api/{$uri}")->assertForbidden();
        }
    }

    #[DataProvider('sharedAdminHrListEndpoints')]
    public function test_shared_admin_and_hr_lists_need_a_login(string $uri): void
    {
        $this->getJson("/api/{$uri}")->assertUnauthorized();
    }
}