<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/open */
class OpenPayrollPeriodRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'open';
    }
}