<?php

namespace App\Http\Requests\Payroll;

use App\Models\Deduction;
use App\Models\DeductionType;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AdjustmentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /payroll/deductions : add a deduction or loan for an employee (Payroll only).
 *  - A type with a balance (a loan): total_amount and installments. One installment is worked out from them.
 *  - Any other type: monthly_amortization, the amount taken every period.
 */
class StoreDeductionRequest extends FormRequest
{
    // decimal(12,2)
    private const MAX_AMOUNT = '9999999999.99';

    public function authorize(): bool
    {
        return $this->user()?->can('create', Deduction::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_id'          => ['required', 'integer', 'exists:employee_information,id'],
            'deduction_type_id'    => ['required', 'integer', 'exists:deduction_types,id'],
            'start_period_id'      => ['required', 'integer', 'exists:payroll_periods,id'],
            'reference_no'         => ['nullable', 'string', 'max:50'],
            'total_amount'         => ['nullable', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
            'installments'         => ['nullable', 'integer', 'min:1', 'max:120'],
            'monthly_amortization' => ['nullable', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists'          => 'The selected employee does not exist.',
            'deduction_type_id.required'  => 'Please choose the kind of deduction.',
            'start_period_id.required'    => 'Please choose the period where it starts.',
            'monthly_amortization.min'    => 'The amount must be more than zero.',
            'total_amount.min'            => 'The total amount must be more than zero.',
            'installments.min'            => 'There must be at least one installment.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $period = PayrollPeriod::find($this->input('start_period_id'));

            if (! AdjustmentService::periodIsEditable($period)) {
                $validator->errors()->add(
                    'start_period_id',
                    'This period is already ' . strtolower($period->status) . '. Choose a period that is still open.'
                );

                return;
            }

            $type = DeductionType::query()
                ->effectiveOn($period->period_start->toDateString())
                ->find($this->input('deduction_type_id'));

            if ($type === null) {
                $validator->errors()->add('deduction_type_id', 'This type is not in use for the chosen period.');

                return;
            }

            if ($type->has_balance) {
                if (! $this->filled('total_amount')) {
                    $validator->errors()->add('total_amount', 'The total amount is required for this kind of deduction.');
                }
                if (! $this->filled('installments')) {
                    $validator->errors()->add('installments', 'The number of installments is required for this kind of deduction.');
                }
            } elseif (! $this->filled('monthly_amortization')) {
                $validator->errors()->add('monthly_amortization', 'The amount taken every period is required.');
            }
        }];
    }
}