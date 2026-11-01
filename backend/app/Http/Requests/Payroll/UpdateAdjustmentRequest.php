<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollAdjustment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /payroll/adjustments/{adjustment} : change the amount and reason of an adjustment (Payroll only). */
class UpdateAdjustmentRequest extends FormRequest
{
    private const MAX_AMOUNT = '9999999999.99';

    public function authorize(): bool
    {
        $adjustment = $this->route('adjustment');

        return $adjustment instanceof PayrollAdjustment && $this->user()?->can('update', $adjustment) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min'      => 'The amount must be more than zero.',
            'reason.required' => 'A reason is required.',
        ];
    }
}