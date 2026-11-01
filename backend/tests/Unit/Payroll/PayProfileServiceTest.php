<?php

namespace Tests\Unit\Payroll;

use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\EmploymentDetail;
use App\Models\User;
use App\Policies\EmployeePayProfilePolicy;
use App\Services\Payroll\PayProfileService;
use App\Services\Payroll\PayrollSettings;
use Carbon\CarbonInterface;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** Pay profiles (step P1). In memory, no database: the A1 settings are faked. */
class PayProfileServiceTest extends TestCase
{
    use MakesUsers;

    private PayProfileService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new class extends PayrollSettings {
            public function allOn(CarbonInterface|string|null $date = null): array
            {
                return ['working_days_divisor' => '261.00', 'hours_per_day' => '8.00'];
            }
        };

        $this->service = new PayProfileService($settings);
    }

    private function salary(int $id, string $type, string $amount, string $from): EmploymentDetail
    {
        return (new EmploymentDetail())->forceFill([
            'id'             => $id,
            'salary_type'    => $type,
            'basic_salary'   => $amount,
            'date_effective' => $from,
        ]);
    }

    private function employee(array $salaries = [], array $attributes = []): EmployeeInformation
    {
        // The attributes passed in win over the defaults below
        $employee = (new EmployeeInformation())->forceFill($attributes + [
            'id'            => 7,
            'sss_no'        => '33-1234567-8',
            'philhealth_no' => '12-345678901-2',
            'pagibig_no'    => '1234-5678-9012',
            'tin_no'        => '123-456-789',
        ]);

        $employee->setRelation('employmentDetails', collect($salaries));

        return $employee;
    }

    private function codes(array $issues): array
    {
        return array_column($issues, 'code');
    }

    public function test_monthly_salary_gives_daily_and_hourly_rate(): void
    {
        // 25,000 x 12 / 261 = 1,149.43 a day ; / 8 = 143.68 an hour
        $rates = $this->service->rates($this->salary(1, 'Monthly', '25000.00', '2026-01-01'), '2026-06-15');

        $this->assertSame('1149.43', $rates['daily_rate']);
        $this->assertSame('143.68', $rates['hourly_rate']);
    }

    public function test_daily_and_hourly_salaries(): void
    {
        $daily = $this->service->rates($this->salary(1, 'Daily', '800.00', '2026-01-01'), '2026-06-15');
        $this->assertSame('800.00', $daily['daily_rate']);
        $this->assertSame('100.00', $daily['hourly_rate']);

        $hourly = $this->service->rates($this->salary(2, 'Hour', '100.00', '2026-01-01'), '2026-06-15');
        $this->assertSame('800.00', $hourly['daily_rate']);
        $this->assertSame('100.00', $hourly['hourly_rate']);
    }

    public function test_commission_and_no_salary_have_no_fixed_rate(): void
    {
        $this->assertSame(
            ['daily_rate' => null, 'hourly_rate' => null],
            $this->service->rates($this->salary(1, 'Commission', '0.00', '2026-01-01'), '2026-06-15')
        );
        $this->assertSame(['daily_rate' => null, 'hourly_rate' => null], $this->service->rates(null, '2026-06-15'));
    }

    public function test_the_rate_in_force_is_the_latest_that_has_started(): void
    {
        $employee = $this->employee([
            $this->salary(1, 'Monthly', '20000.00', '2025-01-01'),
            $this->salary(2, 'Monthly', '22000.00', '2026-03-01'),
            $this->salary(3, 'Monthly', '25000.00', '2027-01-01'), // not started yet
        ]);

        $this->assertSame(2, $this->service->rateInForce($employee, '2026-06-15')->id);
        $this->assertSame(1, $this->service->rateInForce($employee, '2026-02-28')->id);
        $this->assertNull($this->service->rateInForce($employee, '2024-12-31'));
    }

    public function test_history_marks_current_upcoming_and_past(): void
    {
        $employee = $this->employee([
            $this->salary(1, 'Monthly', '20000.00', '2025-01-01'),
            $this->salary(2, 'Monthly', '22000.00', '2026-03-01'),
            $this->salary(3, 'Monthly', '25000.00', '2027-01-01'),
        ]);

        $history = $this->service->history($employee, '2026-06-15');

        $this->assertSame([3, 2, 1], $history->pluck('id')->all()); // newest first
        $this->assertSame(['upcoming', 'current', 'past'], $history->pluck('status')->all());
    }

    public function test_a_complete_employee_has_no_issues(): void
    {
        $employee = $this->employee([$this->salary(1, 'Monthly', '25000.00', '2026-01-01')]);
        $profile  = new EmployeePayProfile();

        $this->assertSame([], $this->service->completeness($employee, $profile, true, '2026-06-15'));
    }

    public function test_missing_salary_ids_and_schedule_are_reported(): void
    {
        $employee = $this->employee([], ['sss_no' => null, 'philhealth_no' => '', 'pagibig_no' => null, 'tin_no' => null]);

        $issues = $this->service->completeness($employee, new EmployeePayProfile(), false, '2026-06-15');

        $this->assertSame(
            ['salary', 'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no', 'schedule'],
            $this->codes($issues)
        );
    }

    public function test_a_contribution_that_does_not_apply_is_not_required(): void
    {
        $employee = $this->employee(
            [$this->salary(1, 'Monthly', '25000.00', '2026-01-01')],
            ['sss_no' => null, 'tin_no' => null]
        );

        $profile = new EmployeePayProfile([
            'sss_applicable' => false,
            'tax_setting'    => EmployeePayProfile::TAX_EXEMPT,
        ]);

        $this->assertSame([], $this->service->completeness($employee, $profile, true, '2026-06-15'));
    }

    public function test_bank_payment_needs_a_bank_name_and_account_number(): void
    {
        $employee = $this->employee([$this->salary(1, 'Monthly', '25000.00', '2026-01-01')]);
        $profile  = new EmployeePayProfile(['payment_method' => EmployeePayProfile::METHOD_BANK]);

        $this->assertSame(
            ['bank_name', 'account_number'],
            $this->codes($this->service->completeness($employee, $profile, true, '2026-06-15'))
        );

        $profile->bank_name      = 'BDO';
        $profile->account_number = '0012345678';

        $this->assertSame([], $this->service->completeness($employee, $profile, true, '2026-06-15'));
    }

    public function test_a_zero_salary_is_reported_except_for_commission(): void
    {
        $zero       = $this->employee([$this->salary(1, 'Monthly', '0.00', '2026-01-01')]);
        $commission = $this->employee([$this->salary(1, 'Commission', '0.00', '2026-01-01')]);

        $this->assertSame(['salary'], $this->codes($this->service->completeness($zero, new EmployeePayProfile(), true, '2026-06-15')));
        $this->assertSame([], $this->service->completeness($commission, new EmployeePayProfile(), true, '2026-06-15'));
    }

    public function test_the_account_number_is_masked_and_hidden(): void
    {
        $this->assertSame('••••••7890', EmployeePayProfile::mask('1234567890'));
        $this->assertSame('••••', EmployeePayProfile::mask('1234'));
        $this->assertNull(EmployeePayProfile::mask(null));
        $this->assertNull(EmployeePayProfile::mask('  '));

        $profile = (new EmployeePayProfile())->forceFill(['account_number' => 'secret']);
        $this->assertArrayNotHasKey('account_number', $profile->toArray());
    }

    public function test_only_payroll_can_change_a_profile_and_only_payroll_and_admin_can_see_it(): void
    {
        $policy  = new EmployeePayProfilePolicy();
        $profile = new EmployeePayProfile();

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL, User::ROLE_ADMIN],
            fn (User $u) => $policy->viewAny($u) && $policy->view($u, $profile),
            'pay profile view'
        );

        $this->assertOnlyTheseRoles(
            [User::ROLE_PAYROLL],
            fn (User $u) => $policy->manage($u) && $policy->update($u, $profile),
            'pay profile change'
        );

        $this->assertOnlyTheseRoles([], fn (User $u) => $policy->delete($u, $profile), 'pay profile delete');
    }
}