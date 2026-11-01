<?php

namespace App\Http\Requests\Payroll;

use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PUT /payroll/pay-profiles/{employee} : change how an employee is paid.
 *
 * The salary is NOT accepted here: Admin and HR change it from the employee profile.
 * With "bank", the bank name is required, and so is the account number unless one is already saved
 * (leave it blank to keep the saved one).
 */
class UpdatePayProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', EmployeePayProfile::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $hired    = $employee instanceof EmployeeInformation ? $employee->date_hired : null;

        $separation = ['nullable', 'date_format:Y-m-d'];

        if ($hired) {
            $separation[] = 'after_or_equal:' . substr((string) $hired, 0, 10);
        }

        return [
            'pay_frequency'         => ['required', Rule::in(array_keys(EmployeePayProfile::FREQUENCIES))],
            'payment_method'        => ['required', Rule::in(array_keys(EmployeePayProfile::METHODS))],
            'bank_name'             => [
                Rule::requiredIf(fn () => $this->input('payment_method') === EmployeePayProfile::METHOD_BANK),
                'nullable', 'string', 'max:100',
            ],
            'account_number'        => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z\- ]+$/'],
            'tax_setting'           => ['required', Rule::in(array_keys(EmployeePayProfile::TAX_SETTINGS))],
            'sss_applicable'        => ['required', 'boolean'],
            'philhealth_applicable' => ['required', 'boolean'],
            'pagibig_applicable'    => ['required', 'boolean'],
            'separation_date'       => $separation,
        ];
    }

    public function messages(): array
    {
        return [
            'pay_frequency.in'               => 'Choose one of the listed pay frequencies.',
            'payment_method.in'              => 'Choose cash or bank transfer.',
            'bank_name.required'             => 'Enter the bank name when paying by bank transfer.',
            'account_number.regex'           => 'The account number can only have letters, numbers, spaces and dashes.',
            'tax_setting.in'                 => 'Choose one of the listed tax settings.',
            'separation_date.date_format'    => 'The separation date must use the format YYYY-MM-DD.',
            'separation_date.after_or_equal' => 'The separation date cannot be before the date hired.',
        ];
    }

    /**
     * Rules that need two fields together. Run only when the field rules passed.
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

                if ($this->input('payment_method') !== EmployeePayProfile::METHOD_BANK) {
                    return;
                }

                $employee = $this->route('employee');
                $saved    = $employee instanceof EmployeeInformation
                    ? EmployeePayProfile::query()->where('employee_id', $employee->id)->first()
                    : null;

                $hasSaved = $saved?->hasAccountNumber() === true;
                $entered  = trim((string) $this->input('account_number')) !== '';

                if (! $hasSaved && ! $entered) {
                    $validator->errors()->add('account_number', 'Enter the bank account number.');
                }
            },
        ];
    }
}