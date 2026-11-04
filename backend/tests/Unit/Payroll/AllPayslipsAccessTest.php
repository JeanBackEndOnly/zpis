<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Policies\PayslipPolicy;
use App\Services\Payroll\AllPayslipsService;
use App\Services\Payroll\PayslipService;
use DomainException;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Payroll steps H2, A6 and P9: the three "All Payslips" screens share one service and one policy.
 * Who sees drafts, who may generate, and that every route keeps its role middleware. No database.
 */
class AllPayslipsAccessTest extends TestCase
{
    use MakesUsers;

    private function slip(bool $released, int $ownerUserId = 99): Payslip
    {
        $slip = new Payslip(['released_at' => $released ? now() : null]);
        $slip->setRelation('employee', $this->employeeRecord(7, $ownerUserId));

        return $slip;
    }

    public function test_only_admin_and_payroll_see_draft_payslips_in_the_list(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_PAYROLL],
            fn (User $u) => AllPayslipsService::includesDrafts($u),
            'draft payslips in All Payslips'
        );
    }

    public function test_only_payroll_can_generate_payslips_from_the_all_payslips_screen(): void
    {
        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => AllPayslipsService::canGenerate($u),
            'generate payslips'
        );
    }

    public function test_only_hr_admin_and_payroll_may_list_everybodys_payslips(): void
    {
        $policy = new PayslipPolicy();

        $this->assertOnlyTheseRoles(
            [User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL],
            fn (User $u) => $policy->viewAny($u),
            'list all payslips'
        );
    }

    public function test_opening_a_draft_payslip_of_somebody_else(): void
    {
        $policy = new PayslipPolicy();

        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN, User::ROLE_PAYROLL],
            fn (User $u) => $policy->view($u, $this->slip(false)),
            'open a draft payslip of somebody else'
        );
    }

    public function test_opening_a_released_payslip_of_somebody_else(): void
    {
        $policy = new PayslipPolicy();

        $this->assertOnlyTheseRoles(
            [User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL],
            fn (User $u) => $policy->view($u, $this->slip(true)),
            'open a released payslip of somebody else'
        );
    }

    public function test_admin_cannot_reprint_or_reissue_only_payroll_can(): void
    {
        $policy = new PayslipPolicy();

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => $policy->reprint($u, $this->slip(true)),
            'reprint a payslip'
        );

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => $policy->reissue($u, $this->slip(true)),
            'reissue a payslip'
        );
    }

    public function test_the_draft_statuses_match_the_rule_of_payslip_generation(): void
    {
        // generateDraft refuses a period in any other status, and refuses a held employee in these.
        // So a status is "generatable" exactly when the refusal is the "on hold" one.
        $service = app(PayslipService::class);

        foreach (PayrollPeriod::STATUSES as $status) {
            $detail = (new PayrollDetail())->forceFill(['id' => 1, 'held' => true]);
            $detail->setRelation('period', (new PayrollPeriod())->forceFill(['id' => 1, 'status' => $status]));

            try {
                $service->generateDraft($detail, null);
                $this->fail("Generating for a held employee in \"{$status}\" must not succeed.");
            } catch (DomainException $e) {
                $accepted = str_contains($e->getMessage(), 'on hold');
            }

            $this->assertSame(
                in_array($status, AllPayslipsService::GENERATABLE_STATUSES, true),
                $accepted,
                "AllPayslipsService::GENERATABLE_STATUSES disagrees with PayslipService for \"{$status}\"."
            );
        }
    }

    public function test_every_all_payslips_route_keeps_login_role_and_rate_limit(): void
    {
        $expected = [
            'hr.payslips.'             => ['hr', 'throttle:hr'],
            'admin.payslips.'          => ['admin', 'throttle:admin'],
            'payroll.all-payslips.'    => ['payroll', 'throttle:payroll'],
        ];

        foreach ($expected as $prefix => $middleware) {
            $found = 0;

            foreach (Route::getRoutes()->getRoutes() as $route) {
                $name = (string) $route->getName();

                if (! str_starts_with($name, $prefix)) {
                    continue;
                }

                $found++;
                $have = array_values(array_filter($route->gatherMiddleware(), 'is_string'));

                foreach (['auth:sanctum', ...$middleware] as $required) {
                    $this->assertContains($required, $have, "{$name} lost its \"{$required}\" middleware.");
                }

                $this->assertSame(['GET', 'HEAD'], $route->methods(), "{$name} must be read only.");
            }

            $this->assertGreaterThanOrEqual(3, $found, "The {$prefix} routes are not registered.");
        }
    }

    public function test_admin_has_no_way_to_generate_or_reprint(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/payslips')) {
                continue;
            }

            $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri() . ' must be read only for Admin.');
        }
    }
}