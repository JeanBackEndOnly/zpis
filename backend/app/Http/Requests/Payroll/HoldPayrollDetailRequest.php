<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollDetail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /payroll/details/{payroll_detail}/hold : hold an employee out of the run, or lift the hold.
 * A reason is required when holding.
 */
class HoldPayrollDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $detail = $this->route('payroll_detail');

        return $detail instanceof PayrollDetail && $this->user()?->can('hold', $detail) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'held'        => ['required', 'boolean'],
            'hold_reason' => ['required_if_accepted:held', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'hold_reason.required_if_accepted' => 'A reason is required to hold an employee.',
        ];
    }
}