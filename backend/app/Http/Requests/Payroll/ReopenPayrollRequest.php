<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/reopen : Admin only, a reason is required and is logged as an override. */
class ReopenPayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'reopen';
    }

    public function rules(): array
    {
        return [
            'reopen_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'reopen_reason.required' => 'A reason is required to reopen a released period.',
            'reopen_reason.min'      => 'Please give a reason of at least 10 characters.',
        ];
    }
}