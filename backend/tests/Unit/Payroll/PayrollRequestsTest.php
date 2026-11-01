<?php

namespace Tests\Unit\Payroll;

use App\Http\Requests\Payroll\ApprovePayrollRequest;
use App\Http\Requests\Payroll\GeneratePayrollYearRequest;
use App\Http\Requests\Payroll\HoldPayrollDetailRequest;
use App\Http\Requests\Payroll\RejectPayrollRequest;
use App\Http\Requests\Payroll\ReopenPayrollRequest;
use App\Http\Requests\Payroll\StoreDeductionRequest;
use App\Http\Requests\Payroll\StorePayrollPeriodRequest;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Who may send each payroll request, and the field rules that need no database.
 * (The "overlap" and "exists" checks need a database and are tested with the feature tests of step P2.)
 */
class PayrollRequestsTest extends TestCase
{
    use MakesUsers;

    /** @template T of FormRequest  @param class-string<T> $class @return T */
    private function requestFor(string $class, string $role, mixed $routeModel = null, string $param = 'payroll_period'): FormRequest
    {
        $request = new $class();
        $request->setUserResolver(fn () => $this->userWithRole($role, 50));

        if ($routeModel !== null) {
            $request->setRouteResolver(fn () => new class($param, $routeModel) {
                public function __construct(private string $param, private mixed $model)
                {
                }

                public function parameter(string $name, mixed $default = null): mixed
                {
                    return $name === $this->param ? $this->model : $default;
                }
            });
        }

        return $request;
    }

    private function period(string $status = 'Under Review'): PayrollPeriod
    {
        return (new PayrollPeriod())->forceFill(['id' => 1, 'status' => $status, 'created_by' => 900, 'submitted_by' => 900]);
    }

    /** @param array<string, mixed> $data */
    private function errorsFor(FormRequest $request, array $data): array
    {
        return Validator::make($data, $request->rules(), $request->messages())->errors()->toArray();
    }

    public function test_only_payroll_can_create_a_period_or_generate_a_year(): void
    {
        foreach ($this->rolesUnderTest() as $role) {
            $expected = $role === User::ROLE_PAYROLL;

            $this->assertSame($expected, $this->requestFor(StorePayrollPeriodRequest::class, $role)->authorize(), "store period as {$role}");
            $this->assertSame($expected, $this->requestFor(GeneratePayrollYearRequest::class, $role)->authorize(), "generate year as {$role}");
            $this->assertSame($expected, $this->requestFor(StoreDeductionRequest::class, $role)->authorize(), "store deduction as {$role}");
        }
    }

    public function test_only_admin_can_approve_reject_and_reopen(): void
    {
        $period = $this->period();

        foreach ($this->rolesUnderTest() as $role) {
            $expected = $role === User::ROLE_ADMIN;

            $this->assertSame($expected, $this->requestFor(ApprovePayrollRequest::class, $role, $period)->authorize(), "approve as {$role}");
            $this->assertSame($expected, $this->requestFor(RejectPayrollRequest::class, $role, $period)->authorize(), "reject as {$role}");
            $this->assertSame($expected, $this->requestFor(ReopenPayrollRequest::class, $role, $period)->authorize(), "reopen as {$role}");
        }
    }

    public function test_an_action_request_without_a_period_is_never_authorized(): void
    {
        // route parameter missing or not a bound PayrollPeriod
        $this->assertFalse($this->requestFor(ApprovePayrollRequest::class, User::ROLE_ADMIN)->authorize());
        $this->assertFalse($this->requestFor(ApprovePayrollRequest::class, User::ROLE_ADMIN, 7)->authorize());
    }

    public function test_the_admin_who_prepared_the_run_cannot_approve_it(): void
    {
        $period = (new PayrollPeriod())->forceFill(['id' => 1, 'status' => 'Under Review', 'submitted_by' => 50]);

        $this->assertFalse($this->requestFor(ApprovePayrollRequest::class, User::ROLE_ADMIN, $period)->authorize()); // user id 50
    }

    public function test_rejecting_needs_a_remark(): void
    {
        $request = $this->requestFor(RejectPayrollRequest::class, User::ROLE_ADMIN, $this->period());

        $this->assertArrayHasKey('rejection_remark', $this->errorsFor($request, []));
        $this->assertArrayHasKey('rejection_remark', $this->errorsFor($request, ['rejection_remark' => 'no']));
        $this->assertSame([], $this->errorsFor($request, ['rejection_remark' => 'Please fix the overtime of Ana.']));
    }

    public function test_reopening_needs_a_real_reason(): void
    {
        $request = $this->requestFor(ReopenPayrollRequest::class, User::ROLE_ADMIN, $this->period('Released'));

        $this->assertArrayHasKey('reopen_reason', $this->errorsFor($request, []));
        $this->assertArrayHasKey('reopen_reason', $this->errorsFor($request, ['reopen_reason' => 'oops']));
        $this->assertSame([], $this->errorsFor($request, ['reopen_reason' => 'Wrong overtime hours for three nurses.']));
    }

    public function test_period_dates_are_checked(): void
    {
        $request = $this->requestFor(StorePayrollPeriodRequest::class, User::ROLE_PAYROLL);

        // pay date before the period end
        $errors = $this->errorsFor($request, [
            'period_type' => 'semi_monthly', 'period_start' => '2026-06-01', 'period_end' => '2026-06-15', 'pay_date' => '2026-06-10',
        ]);
        $this->assertArrayHasKey('pay_date', $errors);

        // end before start
        $errors = $this->errorsFor($request, [
            'period_type' => 'semi_monthly', 'period_start' => '2026-06-15', 'period_end' => '2026-06-01', 'pay_date' => '2026-06-20',
        ]);
        $this->assertArrayHasKey('period_end', $errors);

        // unknown type and bad date format
        $errors = $this->errorsFor($request, [
            'period_type' => 'daily', 'period_start' => '06/01/2026', 'period_end' => '2026-06-15', 'pay_date' => '2026-06-15',
        ]);
        $this->assertArrayHasKey('period_type', $errors);
        $this->assertArrayHasKey('period_start', $errors);

        // a good one passes the field rules
        $this->assertSame([], $this->errorsFor($request, [
            'period_type' => 'semi_monthly', 'period_start' => '2026-06-01', 'period_end' => '2026-06-15', 'pay_date' => '2026-06-15',
        ]));
    }

    public function test_generating_a_year_is_checked(): void
    {
        $request = $this->requestFor(GeneratePayrollYearRequest::class, User::ROLE_PAYROLL);

        $this->assertArrayHasKey('year', $this->errorsFor($request, ['year' => 1900, 'period_type' => 'monthly']));
        $this->assertArrayHasKey('period_type', $this->errorsFor($request, ['year' => 2026, 'period_type' => 'daily']));
        $this->assertSame([], $this->errorsFor($request, ['year' => 2026, 'period_type' => 'monthly', 'pay_day_offset' => 5]));
    }

    public function test_holding_an_employee_needs_a_reason(): void
    {
        $detail  = new PayrollDetail();
        $request = $this->requestFor(HoldPayrollDetailRequest::class, User::ROLE_PAYROLL, $detail, 'payroll_detail');

        $this->assertTrue($request->authorize());
        $this->assertArrayHasKey('hold_reason', $this->errorsFor($request, ['held' => true]));
        $this->assertSame([], $this->errorsFor($request, ['held' => true, 'hold_reason' => 'No time records submitted']));
        $this->assertSame([], $this->errorsFor($request, ['held' => false]));

        $this->assertFalse($this->requestFor(HoldPayrollDetailRequest::class, User::ROLE_ADMIN, $detail, 'payroll_detail')->authorize());
    }

    public function test_deduction_amounts_are_checked(): void
    {
        $request = $this->requestFor(StoreDeductionRequest::class, User::ROLE_PAYROLL);

        $errors = $this->errorsFor($request, [
            'employee_id' => 'abc', 'monthly_amortization' => 0, 'total_amount' => -5, 'installments' => 0,
        ]);

        $this->assertArrayHasKey('employee_id', $errors);
        $this->assertArrayHasKey('deduction_type_id', $errors);
        $this->assertArrayHasKey('start_period_id', $errors);
        $this->assertArrayHasKey('monthly_amortization', $errors);
        $this->assertArrayHasKey('total_amount', $errors);
        $this->assertArrayHasKey('installments', $errors);
    }
}