<?php

namespace Tests\Unit\Payroll;

use App\Models\EmployeeInformation;
use App\Models\Payslip;
use App\Models\User;
use App\Services\Payroll\MyPayslipService;
use Tests\TestCase;

/** Payroll step E1: a person only opens their own released payslip. No database. */
class MyPayslipServiceTest extends TestCase
{
    private function user(string $role, int $id): User
    {
        $u = new User(['user_role' => $role]);
        $u->id = $id;

        return $u;
    }

    private function slip(bool $released, int $ownerUserId): Payslip
    {
        $slip = new Payslip(['released_at' => $released ? now() : null]);
        $slip->setRelation('employee', (new EmployeeInformation())->forceFill(['user_id' => $ownerUserId]));

        return $slip;
    }

    public function test_every_role_opens_its_own_released_payslip(): void
    {
        foreach ([User::ROLE_EMPLOYEE, User::ROLE_HEAD, User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL] as $role) {
            $this->assertTrue(MyPayslipService::canOpen($this->user($role, 10), $this->slip(true, 10)), $role);
        }
    }

    public function test_nobody_opens_a_payslip_that_is_not_released_here(): void
    {
        foreach ([User::ROLE_EMPLOYEE, User::ROLE_ADMIN, User::ROLE_PAYROLL] as $role) {
            $this->assertFalse(MyPayslipService::canOpen($this->user($role, 10), $this->slip(false, 10)), $role);
        }
    }

    public function test_nobody_opens_the_payslip_of_somebody_else_on_this_page(): void
    {
        foreach ([User::ROLE_EMPLOYEE, User::ROLE_HEAD, User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL] as $role) {
            $this->assertFalse(MyPayslipService::canOpen($this->user($role, 10), $this->slip(true, 99)), $role);
        }
    }
}