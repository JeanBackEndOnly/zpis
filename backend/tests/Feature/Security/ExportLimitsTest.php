<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Payroll step X3: tighter request limits on exports and payslip files. No database.
 */
class ExportLimitsTest extends TestCase
{
    use MakesUsers;

    /** @return array<int, Limit> */
    private function limitsOf(string $name, ?User $user = null): array
    {
        $request = Request::create('/x');
        $request->setUserResolver(fn () => $user);

        $limits = call_user_func(RateLimiter::limiter($name), $request);

        return is_array($limits) ? $limits : [$limits];
    }

    public function test_the_export_limiter_exists_and_is_tighter_than_the_normal_one(): void
    {
        [$perMinute, $perHour] = $this->limitsOf('payroll-exports', $this->userWithRole(User::ROLE_PAYROLL, 5));
        [$normal]              = $this->limitsOf('payroll', $this->userWithRole(User::ROLE_PAYROLL, 5));

        $this->assertSame(6, $perMinute->maxAttempts);
        $this->assertSame(1, $perMinute->decaySeconds / 60);
        $this->assertSame(40, $perHour->maxAttempts);
        $this->assertSame(60, $perHour->decaySeconds / 60);
        $this->assertLessThan($normal->maxAttempts, $perMinute->maxAttempts);
    }

    public function test_the_payslip_file_limiter_exists(): void
    {
        [$perMinute, $perHour] = $this->limitsOf('payslip-files', $this->userWithRole(User::ROLE_EMPLOYEE, 6));

        $this->assertSame(30, $perMinute->maxAttempts);
        $this->assertSame(300, $perHour->maxAttempts);
    }

    public function test_the_limits_are_per_person(): void
    {
        $a = $this->limitsOf('payroll-exports', $this->userWithRole(User::ROLE_PAYROLL, 1))[0]->key;
        $b = $this->limitsOf('payroll-exports', $this->userWithRole(User::ROLE_PAYROLL, 2))[0]->key;

        $this->assertNotSame($a, $b);
    }

    public function test_every_export_route_uses_the_export_limit(): void
    {
        $found = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_ends_with((string) $route->getName(), 'reports.export')) {
                continue;
            }

            $found++;
            $this->assertContains('throttle:payroll-exports', $route->gatherMiddleware(), "/{$route->uri()} needs the export limit.");
            $this->assertNotContains('throttle:20,1', $route->gatherMiddleware(), "/{$route->uri()} still has the old limit.");
        }

        $this->assertSame(2, $found, 'Payroll and Admin each have one export route.');
    }

    public function test_every_payslip_file_route_uses_the_file_limit(): void
    {
        $found = 0;

        foreach (Route::getRoutes() as $route) {
            if (! preg_match('#payslips/\{payslip\}/file$#', $route->uri()) && ! preg_match('#my-payslips/\{payslip\}/file$#', $route->uri())) {
                continue;
            }

            $found++;
            $this->assertContains('throttle:payslip-files', $route->gatherMiddleware(), "/{$route->uri()} needs the payslip file limit.");
        }

        // my-payslips, hr, admin, payroll
        $this->assertSame(4, $found);
    }

    public function test_the_seventh_export_in_a_minute_is_refused(): void
    {
        RateLimiter::clear('export|77');
        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 77), 'sanctum');

        // Whatever the report answers (no database here), the limiter counts every call
        for ($i = 1; $i <= 6; $i++) {
            $this->assertNotSame(429, $this->getJson('/api/payroll/reports/register/export')->getStatusCode(), "call {$i}");
        }

        $this->getJson('/api/payroll/reports/register/export')->assertStatus(429);
    }

    public function test_one_person_hitting_the_limit_does_not_block_another(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 78), 'sanctum');
        for ($i = 0; $i < 7; $i++) {
            $this->getJson('/api/payroll/reports/register/export');
        }

        $this->actingAs($this->userWithRole(User::ROLE_PAYROLL, 79), 'sanctum');

        $this->assertNotSame(429, $this->getJson('/api/payroll/reports/register/export')->getStatusCode());
    }
}