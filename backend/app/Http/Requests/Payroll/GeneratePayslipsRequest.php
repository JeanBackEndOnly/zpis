<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * POST /payroll/payroll-periods/{payroll_period}/payslips/generate : make the draft payslips of a computed run.
 * employee_ids is optional: leave it out for everyone.
 */
class GeneratePayslipsRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'compute'; // Payroll only
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_ids'   => ['nullable', 'array', 'max:2000'],
            'employee_ids.*' => ['integer', 'distinct', 'exists:employee_information,id'],
        ];
    }
}