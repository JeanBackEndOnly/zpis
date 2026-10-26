<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /payroll/periods/generate : create a whole year of periods from the pay frequency (step P2).
 * pay_day_offset = how many days after the period end the pay date falls (0 = on the last day).
 */
class GeneratePayrollYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PayrollPeriod::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'year'           => ['required', 'integer', 'min:2000', 'max:2100'],
            'period_type'    => ['required', 'string', Rule::in(PayrollPeriod::TYPES)],
            'pay_day_offset' => ['nullable', 'integer', 'min:0', 'max:15'],
        ];
    }

    public function messages(): array
    {
        return [
            'period_type.in' => 'Choose monthly, semi-monthly or weekly.',
        ];
    }
}