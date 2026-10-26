<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/approve : Admin only, never the person who prepared the run. */
class ApprovePayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'approve';
    }

    public function rules(): array
    {
        return [
            'approval_remark' => ['nullable', 'string', 'max:1000'],
        ];
    }
}