<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollSetting;
use App\Services\Payroll\PayrollSettings;
use App\Support\Payroll\PayrollSettingDefinitions;
use DomainException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * PUT /admin/payroll-settings/{key} : change one payroll setting (Admin only).
 * The value must fit the setting (see PayrollSettingDefinitions), the effective date is required
 * and a reason is required, because every change is audited with the old and new value.
 */
class UpdatePayrollSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', PayrollSetting::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'value'          => ['required'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'reason'         => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'value.required'          => 'Enter the new value.',
            'effective_from.required' => 'Choose the date the new value starts.',
            'effective_from.date_format' => 'The start date must use the format YYYY-MM-DD.',
            'reason.required'         => 'A reason is required to change a payroll setting.',
            'reason.min'              => 'Please give a reason of at least 5 characters.',
        ];
    }

    /**
     * Runs after the field rules, and only when they all passed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $key = (string) $this->route('key');

                if (! PayrollSettingDefinitions::has($key)) {
                    $validator->errors()->add('value', 'This is not a payroll setting.');

                    return;
                }

                try {
                    PayrollSettingDefinitions::normalize($key, $this->input('value'));
                } catch (InvalidArgumentException $e) {
                    $validator->errors()->add('value', $e->getMessage());

                    return;
                }

                try {
                    app(PayrollSettings::class)->assertDateAllowed((string) $this->input('effective_from'));
                } catch (DomainException $e) {
                    $validator->errors()->add('effective_from', $e->getMessage());
                }
            },
        ];
    }
}