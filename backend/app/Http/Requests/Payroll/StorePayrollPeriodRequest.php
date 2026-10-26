<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;

/** POST /payroll/periods : create one period (Payroll only). */
class StorePayrollPeriodRequest extends PayrollPeriodDatesRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PayrollPeriod::class) === true;
    }

    protected function ignoredPeriodId(): ?int
    {
        return null;
    }
}