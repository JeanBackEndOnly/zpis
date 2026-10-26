<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/close : Payroll closes a released period for good. */
class ClosePayrollPeriodRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'close';
    }
}