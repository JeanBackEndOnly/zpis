<?php

namespace App\Http\Requests\Payroll;

use App\Models\Deduction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /payroll/deductions : add a deduction or loan for an employee (Payroll only).
 * Covers the columns that exist today. Step P4 adds the type, installments and start period.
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
            'monthly_amortization' => ['required', 'numeric', 'min:0.01', 'max:' . self::MAX_AMOUNT],
            'remaining_balance'    => ['required', 'numeric', 'min:0', 'max:' . self::MAX_AMOUNT],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists'            => 'The selected employee does not exist.',
            'monthly_amortization.min'      => 'The monthly amount must be more than zero.',
            'remaining_balance.min'         => 'The balance cannot be negative.',
        ];
    }
}