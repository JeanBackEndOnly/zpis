<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Payroll step X3: role access tests for ALL FIVE roles (Employee, Head, HR, Admin, Payroll) plus a visitor
 * who is not logged in and a made-up role. It follows the "Who can do what, side by side" table of the payroll plan.
 * No database.
 *
 *  1. Behaviour: every payroll URL answers 401 to a visitor, 403 to every role that does not
 *     own it, and something other than 401/403 to the roles that do (the controller may fail without a
 *     database; only the wall is tested).
 *  2. Structure: EVERY payroll route, with or without an {id}, keeps its role middleware, its login check and
 *     a request limit. Add a payroll route and forget the wall, and this test names the route.
 */
class PayrollRoleAccessTest extends TestCase
{
    use MakesUsers;

    /**
     * URL => the roles that may pass the wall. Everyone else must get 403.
     *
     * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
     */
    public static function walls(): array
    {
        $payroll = [User::ROLE_PAYROLL];
        $admin   = [User::ROLE_ADMIN];
        $hr      = [User::ROLE_HR];

        $map = [
            // Payroll group: only the Payroll role
            ['GET', 'payroll/access', $payroll],
            ['GET', 'payroll/dashboard', $payroll],
            ['GET', 'payroll/activity-log', $payroll],
            ['GET', 'payroll/pay-profiles', $payroll],
            ['PUT', 'payroll/pay-profiles/1', $payroll],
            ['GET', 'payroll/adjustments', $payroll],
            ['POST', 'payroll/adjustments', $payroll],
            ['GET', 'payroll/deductions', $payroll],
            ['POST', 'payroll/deductions', $payroll],
            ['GET', 'payroll/holidays', $payroll],
            ['POST', 'payroll/holidays', $payroll],
            ['GET', 'payroll/payroll-tables/coverage', $payroll],
            ['GET', 'payroll/payroll-periods', $payroll],
            ['POST', 'payroll/payroll-periods', $payroll],
            ['POST', 'payroll/payroll-periods/generate', $payroll],
            ['GET', 'payroll/payroll-runs', $payroll],
            ['GET', 'payroll/reports/options', $payroll],
            ['GET', 'payroll/reports/register', $payroll],
            ['GET', 'payroll/reports/register/export', $payroll],
            ['GET', 'payroll/payslips', $payroll],
            ['GET', 'payroll/payslips/options', $payroll],

            // Admin payroll screens: only Admin (Payroll can NOT approve, change settings or tables)
            ['GET', 'admin/payroll-settings', $admin],
            ['GET', 'admin/payroll-approvals', $admin],
            ['GET', 'admin/payroll-tables/coverage', $admin],
            ['GET', 'admin/holidays', $admin],
            ['POST', 'admin/holidays', $admin],
            ['GET', 'admin/reports/options', $admin],
            ['GET', 'admin/reports/register/export', $admin],
            ['GET', 'admin/payslips', $admin],
            ['GET', 'admin/payslips/options', $admin],

            // All Payslips for HR: only HR
            ['GET', 'hr/payslips', $hr],
            ['GET', 'hr/payslips/options', $hr],
        ];

        $cases = [];

        foreach ($map as [$method, $uri, $allowed]) {
            $cases["{$method} /api/{$uri}"] = [$method, $uri, $allowed];
        }

        return $cases;
    }

    #[DataProvider('walls')]
    public function test_a_visitor_without_login_gets_401(string $method, string $uri, array $allowed): void
    {
        $this->json($method, "/api/{$uri}")->assertUnauthorized();
    }

    #[DataProvider('walls')]
    public function test_every_role_that_does_not_own_the_screen_gets_403(string $method, string $uri, array $allowed): void
    {
        foreach ($this->rolesUnderTest() as $index => $role) {
            if (in_array($role, $allowed, true)) {
                continue;
            }

            $this->actingAs($this->userWithRole($role, 100 + $index), 'sanctum');

            $this->assertSame(
                403,
                $this->json($method, "/api/{$uri}")->getStatusCode(),
                "{$role} must be refused {$method} /api/{$uri}."
            );
        }
    }

    #[DataProvider('walls')]
    public function test_the_owning_role_is_let_through_the_wall(string $method, string $uri, array $allowed): void
    {
        foreach ($allowed as $role) {
            $this->actingAs($this->userWithRole($role, 200), 'sanctum');

            // A missing database may turn the answer into 500 or 422; only 401 and 403 mean "walled off"
            $this->assertNotContains(
                $this->json($method, "/api/{$uri}")->getStatusCode(),
                [401, 403],
                "{$role} must pass the wall of {$method} /api/{$uri}."
            );
        }
    }

    // -----------------------------------------------------------------------------------------------------------------
    // My Payslip: every signed-in role, but only with a login
    // -----------------------------------------------------------------------------------------------------------------

    public function test_my_payslip_needs_a_login(): void
    {
        $this->getJson('/api/my-payslips')->assertUnauthorized();
    }

    public function test_all_five_roles_can_reach_my_payslip(): void
    {
        foreach (User::ROLES as $index => $role) {
            $this->actingAs($this->userWithRole($role, 300 + $index), 'sanctum');

            $this->assertNotContains(
                $this->getJson('/api/my-payslips')->getStatusCode(),
                [401, 403],
                "{$role} must be able to open My Payslip."
            );
        }
    }

    public function test_every_role_has_its_own_payslip_nav_wall_and_none_sees_another_roles_all_payslips(): void
    {
        // The matrix row "See anyone's released payslip": Employee No, Head No, HR Yes, Admin Yes, Payroll Yes.
        $all = [
            User::ROLE_EMPLOYEE => null,
            User::ROLE_HEAD     => null,
            User::ROLE_HR       => 'hr/payslips',
            User::ROLE_ADMIN    => 'admin/payslips',
            User::ROLE_PAYROLL  => 'payroll/payslips',
        ];

        foreach ($all as $role => $ownUri) {
            $this->actingAs($this->userWithRole($role, 400), 'sanctum');

            foreach (['hr/payslips', 'admin/payslips', 'payroll/payslips'] as $uri) {
                $status = $this->getJson("/api/{$uri}")->getStatusCode();

                if ($uri === $ownUri) {
                    $this->assertNotContains($status, [401, 403], "{$role} → /api/{$uri}");
                } else {
                    $this->assertSame(403, $status, "{$role} must NOT reach /api/{$uri}.");
                }
            }
        }
    }

    public function test_head_and_employee_never_reach_any_payroll_url(): void
    {
        foreach ([User::ROLE_EMPLOYEE, User::ROLE_HEAD] as $role) {
            $this->actingAs($this->userWithRole($role, 500), 'sanctum');

            foreach (self::walls() as [$method, $uri]) {
                $this->assertSame(403, $this->json($method, "/api/{$uri}")->getStatusCode(), "{$role} → {$method} /api/{$uri}");
            }
        }
    }

    public function test_payroll_cannot_reach_any_admin_only_payroll_screen(): void
    {
        // Matrix: Payroll cannot approve, reopen, edit settings or tables
        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 501), 'sanctum');

        foreach ([
            'admin/payroll-settings', 'admin/payroll-approvals', 'admin/payroll-tables/coverage', 'admin/holidays',
        ] as $uri) {
            $this->getJson("/api/{$uri}")->assertForbidden();
        }

        foreach (['approve', 'reject', 'release', 'reopen'] as $action) {
            // The wall answers before the period is looked up, so a made-up id is fine here
            $this->postJson("/api/admin/payroll-approvals/999999/{$action}")->assertForbidden();
        }
    }

    public function test_admin_cannot_prepare_payroll(): void
    {
        // Matrix: Admin does not compute payroll, add deductions or adjustments, or change pay profiles
        $this->actingAs($this->userWithRole(User::ROLE_ADMIN, 502), 'sanctum');

        foreach ([
            ['POST', 'payroll/payroll-periods/1/compute'],
            ['PUT', 'payroll/payroll-periods/1/submit'],
            ['POST', 'payroll/adjustments'],
            ['POST', 'payroll/deductions'],
            ['PUT', 'payroll/pay-profiles/1'],
            ['POST', 'payroll/payslips/1/reprint'],
        ] as [$method, $uri]) {
            $this->json($method, "/api/{$uri}")->assertForbidden();
        }
    }

    public function test_hr_can_open_payslips_but_not_any_payroll_screen(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_HR, 503), 'sanctum');

        foreach (['payroll/dashboard', 'payroll/payroll-periods', 'admin/payroll-approvals', 'admin/payroll-settings'] as $uri) {
            $this->getJson("/api/{$uri}")->assertForbidden();
        }

        $this->assertNotContains($this->getJson('/api/hr/payslips')->getStatusCode(), [401, 403]);
    }

    // -----------------------------------------------------------------------------------------------------------------
    // Structure: every payroll route keeps its wall
    // -----------------------------------------------------------------------------------------------------------------

    /** @return array<int, \Illuminate\Routing\Route> */
    private function payrollRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (preg_match('#^api/(payroll|my-payslips)(/|$)#', $uri)
                || preg_match('#^api/(admin|hr)/(payroll-|holidays|reports|payslips)#', $uri)) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    public function test_there_are_payroll_routes_to_check(): void
    {
        $this->assertGreaterThan(60, count($this->payrollRoutes()));
    }

    public function test_every_payroll_route_has_a_login_a_role_wall_and_a_request_limit(): void
    {
        foreach ($this->payrollRoutes() as $route) {
            $uri        = $route->uri();
            $middleware = $route->gatherMiddleware();
            $label      = implode('|', $route->methods()) . ' /' . $uri;

            $this->assertContains('auth:sanctum', $middleware, "{$label} needs a login.");

            $this->assertNotEmpty(
                array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')),
                "{$label} needs a request limit."
            );

            // Which wall? my-payslips is for every signed-in role (the service checks ownership), the rest has a role
            $expected = match (true) {
                str_starts_with($uri, 'api/my-payslips') => null,
                str_starts_with($uri, 'api/payroll/')    => 'payroll',
                str_starts_with($uri, 'api/hr/')         => 'hr',
                default                                  => 'admin',
            };

            if ($expected !== null) {
                $this->assertContains($expected, $middleware, "{$label} must be walled to the {$expected} role.");
            }
        }
    }

    public function test_the_admin_only_actions_cannot_be_reached_from_the_payroll_group(): void
    {
        $forbidden = [
            '#^api/payroll/payroll-approvals#',
            '#^api/payroll/payroll-settings#',
            '#^api/payroll/payroll-tables/\{table\}/\{id\}#', // Payroll sees the tables, it never edits them
        ];

        foreach (Route::getRoutes() as $route) {
            foreach ($forbidden as $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $route->uri(), "/{$route->uri()} must not exist for Payroll.");
            }

            if (str_starts_with($route->uri(), 'api/payroll/payroll-tables/')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), "/{$route->uri()}: Payroll may only VIEW the tables.");
            }
        }
    }

    public function test_payroll_reports_cannot_be_changed_by_admin(): void
    {
        // A7: Admin reads and exports the reports, nothing else
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/admin/reports#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), "/{$route->uri()}: Admin reports are read only.");
            }
        }
    }

    public function test_admin_cannot_generate_reprint_or_reissue_payslips(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/admin/payslips') || str_starts_with($route->uri(), 'api/hr/payslips')
                || str_starts_with($route->uri(), 'api/my-payslips')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), "/{$route->uri()}: payslips are read only here.");
            }
        }
    }
}