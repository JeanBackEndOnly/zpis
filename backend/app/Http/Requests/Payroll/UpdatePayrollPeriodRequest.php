<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;

/**
 * PUT /payroll/periods/{payroll_period} : change the dates of a period.
 * Only Payroll, and only while the period is still Draft or Open (PayrollPeriodPolicy::update).
 */
class UpdatePayrollPeriodRequest extends PayrollPeriodDatesRequest
{
    public function authorize(): bool
    {
        $period = $this->route('payroll_period');

        return $period instanceof PayrollPeriod && $this->user()?->can('update', $period) === true;
    }

    protected function ignoredPeriodId(): ?int
    {
        $period = $this->route('payroll_period');

        return $period instanceof PayrollPeriod ? (int) $period->getKey() : null;
    }
}