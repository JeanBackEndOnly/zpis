<?php

namespace App\Http\Requests\Payroll;

use App\Models\ContributionTable;
use App\Models\RateTable;
use App\Models\TaxTable;
use App\Support\Payroll\PayrollTableDefinitions as Tables;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /admin/payroll-tables/{table}        add a row
 * PUT  /admin/payroll-tables/{table}/{id}   edit a row
 *
 * One request for the five payroll tables: the rules depend on {table} (see PayrollTableDefinitions).
 * Overlapping brackets and approved periods are checked by PayrollTableService, which answers with a clear message.
 */
class PayrollTableRequest extends FormRequest
{
    private const BOOLEANS = ['is_loan', 'has_balance', 'taxable', 'recurring'];

    public function authorize(): bool
    {
        $slug = (string) $this->route('table');

        if (! Tables::has($slug)) {
            return false;
        }

        $model = Tables::model($slug);

        if ($this->isMethod('POST')) {
            return $this->user()?->can('create', $model) === true;
        }

        $row = $model::query()->find($this->route('id'));

        // A missing row is answered with "not found" by the controller; the person must still be allowed to edit
        return $row
            ? $this->user()?->can('update', $row) === true
            : $this->user()?->can('create', $model) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $dates = [
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];

        $amount  = ['numeric', 'min:0', 'max:9999999999.99'];
        $ignoreId = $this->route('id');

        return match ((string) $this->route('table')) {
            Tables::CONTRIBUTION => [
                'agency'         => ['required', Rule::in(array_keys(ContributionTable::AGENCIES))],
                'bracket_min'    => ['required', ...$amount],
                'bracket_max'    => ['nullable', ...$amount, 'gt:bracket_min'],
                'calc_type'      => ['required', Rule::in([ContributionTable::CALC_FIXED, ContributionTable::CALC_RATE])],
                'employee_share' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'employer_share' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            ] + $dates,

            Tables::TAX => [
                'period_type'    => ['required', Rule::in(array_keys(TaxTable::PERIOD_TYPES))],
                'bracket_min'    => ['required', ...$amount],
                'bracket_max'    => ['nullable', ...$amount, 'gt:bracket_min'],
                'base_tax'       => ['required', ...$amount],
                'rate_on_excess' => ['required', 'numeric', 'between:0,100'],
            ] + $dates,

            Tables::RATE => [
                'day_type'   => ['required', Rule::in(array_keys(RateTable::DAY_TYPES))],
                'component'  => ['required', Rule::in(array_keys(RateTable::COMPONENTS))],
                'multiplier' => ['required', 'numeric', 'between:0,10'],
            ] + $dates,

            Tables::DEDUCTION => [
                'name'        => ['required', 'string', 'max:100', Rule::unique('deduction_types', 'name')->ignore($ignoreId)],
                'priority'    => ['required', 'integer', 'between:1,999'],
                'is_loan'     => ['required', 'boolean'],
                'has_balance' => ['required', 'boolean'],
            ] + $dates,

            Tables::EARNING => [
                'name'      => ['required', 'string', 'max:100', Rule::unique('earning_types', 'name')->ignore($ignoreId)],
                'taxable'   => ['required', 'boolean'],
                'recurring' => ['required', 'boolean'],
            ] + $dates,

            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'effective_from.required'        => 'Enter the date this row starts.',
            'effective_from.date_format'     => 'The start date must use the format YYYY-MM-DD.',
            'effective_to.date_format'       => 'The end date must use the format YYYY-MM-DD.',
            'effective_to.after_or_equal'    => 'The end date cannot be before the start date.',
            'bracket_min.required'           => 'Enter where the bracket starts.',
            'bracket_max.gt'                 => 'The bracket must end above where it starts, or have no limit.',
            'name.unique'                    => 'That name is already used.',
            'multiplier.between'             => 'The multiplier must be between 0 and 10.',
            'rate_on_excess.between'         => 'The rate must be between 0 and 100 percent.',
            'priority.between'               => 'The priority must be a number from 1 to 999.',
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

                $slug = (string) $this->route('table');

                // A percent cannot be more than 100
                if ($slug === Tables::CONTRIBUTION && $this->input('calc_type') === ContributionTable::CALC_RATE) {
                    foreach (['employee_share', 'employer_share'] as $field) {
                        if ((float) $this->input($field) > 100) {
                            $validator->errors()->add($field, 'A rate is a percent and cannot be more than 100.');
                        }
                    }
                }

                // Night differential belongs to "any day"; every other component belongs to a real day type
                if ($slug === Tables::RATE) {
                    $isNight = $this->input('component') === 'night_differential';
                    $isAll   = $this->input('day_type') === RateTable::DAY_TYPE_ALL;

                    if ($isNight && ! $isAll) {
                        $validator->errors()->add('day_type', 'Night differential applies to any day: choose "Any day".');
                    } elseif (! $isNight && $isAll) {
                        $validator->errors()->add('day_type', 'Choose a day type. "Any day" is only for night differential.');
                    }
                }
            },
        ];
    }

    /**
     * The values to save: only the fields of the table, with real booleans and nulls.
     *
     * @return array<string, mixed>
     */
    public function tableData(): array
    {
        $validated = $this->validated();
        $data      = [];

        foreach (Tables::get((string) $this->route('table'))['fields'] as $field) {
            $value = $validated[$field] ?? null;

            $data[$field] = in_array($field, self::BOOLEANS, true)
                ? filter_var($value, FILTER_VALIDATE_BOOLEAN)
                : ($value === '' ? null : $value);
        }

        return $data;
    }
}