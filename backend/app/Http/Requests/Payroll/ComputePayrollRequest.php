<?php

namespace App\Http\Requests\Payroll;

/**
 * POST /payroll/periods/{payroll_period}/compute  (also used to recompute)
 * employee_ids is optional: leave it out to compute everyone, or send some to compute only those.
 */
class ComputePayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'compute';
    }

    public function rules(): array
    {
        return [
            'employee_ids'   => ['nullable', 'array', 'max:2000'],
            'employee_ids.*' => ['integer', 'distinct', 'exists:employee_information,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_ids.*.exists' => 'One of the selected employees does not exist.',
        ];
    }
}