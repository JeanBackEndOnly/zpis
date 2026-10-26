<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/reject : Admin only, a remark is required. */
class RejectPayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'reject';
    }

    public function rules(): array
    {
        return [
            'rejection_remark' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rejection_remark.required' => 'Please tell Payroll what must be fixed.',
            'rejection_remark.min'      => 'The remark must be at least 5 characters.',
        ];
    }
}