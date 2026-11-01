<?php

namespace App\Http\Requests\Payroll;

use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AdjustmentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /payroll/adjustments : add a one-time earning, commission, correction or deduction (Payroll only).
 * A reason is required. The period must still be Draft, Open or Computed.
 */
class StoreAdjustmentRequest extends FormRequest
{
    private const MAX_AMOUNT = '9999999999.99';

    public function authorize(): bool
    {
        return $this->user()?->can('create', PayrollAdjustment::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_id'       => ['required', 'integer', 'exists:employee_information,id'],
            'payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'kind'              => ['required', 'in:' . implode(',', PayrollAdjustment::KINDS)],
            'earning_type_id'   => ['nullable', 'required_if:kind,earning', 'integer', 'exists:earning_types,id'],
            'deduction_type_id' => ['nullable', 'required_if:kind,deduction', 'integer', 'exists:deduction_types,id'],
            'amount'            => ['required', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
            'reason'            => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists'          => 'The selected employee does not exist.',
            'earning_type_id.required_if' => 'Please choose the kind of earning.',
            'deduction_type_id.required_if' => 'Please choose the kind of deduction.',
            'amount.min'                  => 'The amount must be more than zero.',
            'reason.required'             => 'A reason is required.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $period = PayrollPeriod::find($this->input('payroll_period_id'));

            if (! AdjustmentService::periodIsEditable($period)) {
                $validator->errors()->add(
                    'payroll_period_id',
                    'This period is already ' . strtolower($period->status) . '. Choose a period that is still open.'
                );

                return;
            }

            $date = $period->period_start->toDateString();

            $valid = $this->input('kind') === PayrollAdjustment::KIND_EARNING
                ? EarningType::query()->effectiveOn($date)->whereKey($this->input('earning_type_id'))->exists()
                : DeductionType::query()->effectiveOn($date)->whereKey($this->input('deduction_type_id'))->exists();

            if (! $valid) {
                $validator->errors()->add(
                    $this->input('kind') === PayrollAdjustment::KIND_EARNING ? 'earning_type_id' : 'deduction_type_id',
                    'This type is not in use for the chosen period.'
                );
            }
        }];
    }
}