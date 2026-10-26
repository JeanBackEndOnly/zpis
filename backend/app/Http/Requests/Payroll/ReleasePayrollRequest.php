<?php

namespace App\Http\Requests\Payroll;

/** PUT /payroll/periods/{payroll_period}/release : Admin only. Locks the period and publishes the payslips. */
class ReleasePayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'release';
    }
}