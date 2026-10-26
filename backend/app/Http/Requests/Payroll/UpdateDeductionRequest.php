<?php

namespace App\Http\Requests\Payroll;

use App\Models\Deduction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /payroll/deductions/{deduction} : change a deduction (Payroll only). The employee cannot be changed. */
class UpdateDeductionRequest extends FormRequest
{
    private const MAX_AMOUNT = '9999999999.99';

    public function authorize(): bool
    {
        $deduction = $this->route('deduction');

        return $deduction instanceof Deduction && $this->user()?->can('update', $deduction) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'monthly_amortization' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
            'remaining_balance'    => ['sometimes', 'required', 'numeric', 'min:0', 'max:' . self::MAX_AMOUNT],
        ];
    }

    public function messages(): array
    {
        return [
            'monthly_amortization.min' => 'The monthly amount must be more than zero.',
            'remaining_balance.min'    => 'The balance cannot be negative.',
        ];
    }
}