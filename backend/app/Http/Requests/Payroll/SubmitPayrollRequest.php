<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;
use Illuminate\Validation\Validator;

/**
 * PUT /payroll/periods/{payroll_period}/submit : send the computed run to Admin.
 * Only one period can be under review at a time (step P2 rule).
 */
class SubmitPayrollRequest extends PayrollPeriodActionRequest
{
    protected function ability(): string
    {
        return 'submit';
    }

    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $period = $this->route('payroll_period');

                if (! $period instanceof PayrollPeriod || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $other = PayrollPeriod::query()
                    ->where('status', PayrollPeriod::STATUS_UNDER_REVIEW)
                    ->whereKeyNot($period->getKey())
                    ->first();

                if ($other) {
                    $validator->errors()->add(
                        'payroll_period',
                        'The period of ' . $other->period_start->format('M j') . ' to ' . $other->period_end->format('M j, Y')
                        . ' is still under review. Only one period can be reviewed at a time.'
                    );
                }
            },
        ];
    }
}