<?php

namespace Tests\Unit\Payroll;

use App\Models\EmployeeInformation;
use App\Models\Payslip;
use App\Models\User;
use App\Policies\PayslipPolicy;
use App\Services\Payroll\PayslipBuilder;
use Tests\TestCase;

/** Payroll step P7: payslip contents and who can open a payslip. No database. */
class PayslipTest extends TestCase
{
    private function user(string $role, int $id): User
    {
        $u = new User(['user_role' => $role]);
        $u->id = $id;

        return $u;
    }

    private function slip(bool $released, int $ownerUserId = 10): Payslip
    {
        $slip = new Payslip(['released_at' => $released ? now() : null]);
        $slip->setRelation('employee', (new EmployeeInformation())->forceFill(['user_id' => $ownerUserId]));

        return $slip;
    }

    public function test_attendance_block_adds_up_hours_and_holidays(): void
    {
        $a = PayslipBuilder::attendance([
            'present_days' => 11, 'absent_days' => 1, 'late_minutes' => 30, 'undertime_minutes' => 15,
            'paid_leave_days' => 2, 'unpaid_leave_days' => 0,
            'regular_minutes' => 4800, 'regular_holiday_minutes' => 480, 'rest_day_minutes' => 120,
            'regular_holiday_days' => 1, 'special_holiday_days' => 1, 'night_minutes' => 90,
        ], ['ordinary' => 120, 'rest_day' => 60]);

        $this->assertSame(11, $a['days_worked']);
        $this->assertSame(90.0, $a['hours_worked']);   // (4800 + 480 + 120) / 60
        $this->assertSame(2, $a['holiday_days']);
        $this->assertSame(1.5, $a['night_hours']);
        $this->assertSame(3.0, $a['overtime_hours']);  // 180 minutes
    }

    public function test_tracking_lists_only_deductions_with_a_balance(): void
    {
        $rows = PayslipBuilder::tracking([
            ['description' => 'SSS loan', 'amount' => '500.00', 'meta' => [
                'reference_no' => 'L-1', 'due' => '500.00', 'unpaid' => '0.00',
                'balance_before' => '5000.00', 'balance_after' => '4500.00', 'installments_left' => 9,
            ]],
            ['description' => 'Union dues', 'amount' => '100.00', 'meta' => ['due' => '100.00']],
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame('SSS loan', $rows[0]['description']);
        $this->assertSame('5000.00', $rows[0]['balance_before']);
        $this->assertSame('500.00', $rows[0]['deducted']);
        $this->assertSame('4500.00', $rows[0]['balance_after']);
        $this->assertSame(9, $rows[0]['installments_left']);
    }

    public function test_year_to_date_totals_add_up_without_drift(): void
    {
        $zero = ['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00', 'tax_deduction' => '0.00'];

        $ytd = PayslipBuilder::sumYtd([
            ['gross_pay' => '13050.10', 'total_deductions' => '4225.05', 'net_pay' => '8825.05'] + $zero,
            ['gross_pay' => '13050.20', 'total_deductions' => '4000.10', 'net_pay' => '9050.10'] + $zero,
        ]);

        $this->assertSame('26100.30', $ytd['gross']);
        $this->assertSame('8225.15', $ytd['total_deductions']);
        $this->assertSame('17875.15', $ytd['net']);
        $this->assertSame('0.00', $ytd['sss']);
    }

    public function test_employee_and_head_see_only_their_own_released_payslip(): void
    {
        $policy = new PayslipPolicy();

        foreach ([User::ROLE_EMPLOYEE, User::ROLE_HEAD] as $role) {
            $me = $this->user($role, 10);

            $this->assertTrue($policy->view($me, $this->slip(true, 10)));
            $this->assertFalse($policy->view($me, $this->slip(false, 10)), 'draft is hidden');
            $this->assertFalse($policy->view($me, $this->slip(true, 99)), "someone else's payslip");
            $this->assertFalse($policy->viewAny($me));
        }
    }

    public function test_hr_sees_every_released_payslip_but_no_drafts(): void
    {
        $policy = new PayslipPolicy();
        $hr     = $this->user(User::ROLE_HR, 5);

        $this->assertTrue($policy->view($hr, $this->slip(true, 99)));
        $this->assertFalse($policy->view($hr, $this->slip(false, 99)));
        $this->assertTrue($policy->viewAny($hr));
    }

    public function test_admin_and_payroll_see_drafts_and_only_payroll_generates(): void
    {
        $policy  = new PayslipPolicy();
        $admin   = $this->user(User::ROLE_ADMIN, 1);
        $payroll = $this->user(User::ROLE_PAYROLL, 2);

        foreach ([$admin, $payroll] as $u) {
            $this->assertTrue($policy->view($u, $this->slip(false, 99)));
            $this->assertTrue($policy->view($u, $this->slip(true, 99)));
        }

        $this->assertTrue($policy->generate($payroll));
        $this->assertFalse($policy->generate($admin));
        $this->assertTrue($policy->reprint($payroll, $this->slip(true)));
        $this->assertFalse($policy->reprint($admin, $this->slip(true)));
    }

    public function test_only_a_released_payslip_can_be_reissued(): void
    {
        $policy  = new PayslipPolicy();
        $payroll = $this->user(User::ROLE_PAYROLL, 2);

        $this->assertTrue($policy->reissue($payroll, $this->slip(true)));
        $this->assertFalse($policy->reissue($payroll, $this->slip(false)));
        $this->assertFalse($policy->reissue($this->user(User::ROLE_ADMIN, 1), $this->slip(true)));
    }
}