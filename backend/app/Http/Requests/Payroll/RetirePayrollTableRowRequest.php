<?php

namespace App\Http\Requests\Payroll;

use App\Support\Payroll\PayrollTableDefinitions as Tables;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /admin/payroll-tables/{table}/{id}/retire : end a row on a date (Admin only). */
class RetirePayrollTableRowRequest extends FormRequest
{
    public function authorize(): bool
    {
        $slug = (string) $this->route('table');

        if (! Tables::has($slug)) {
            return false;
        }

        $model = Tables::model($slug);
        $row   = $model::query()->find($this->route('id'));

        return $row
            ? $this->user()?->can('update', $row) === true
            : $this->user()?->can('create', $model) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'effective_to' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'effective_to.required'    => 'Choose the last day this row is valid.',
            'effective_to.date_format' => 'The end date must use the format YYYY-MM-DD.',
        ];
    }
}