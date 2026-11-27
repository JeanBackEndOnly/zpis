<?php

namespace App\Http\Requests\Payroll;

use App\Models\Holiday;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /admin/holidays/copy and POST /payroll/holidays/copy : copy one year's holidays into another year (Admin and Payroll). */
class CopyHolidaysRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('copy', Holiday::class) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_year' => ['required', 'integer', 'between:2000,2100'],
            'to_year'   => ['required', 'integer', 'between:2000,2100', 'different:from_year'],
        ];
    }

    public function messages(): array
    {
        return [
            'from_year.required' => 'Choose the year to copy from.',
            'from_year.integer'  => 'The year to copy from must be a number.',
            'from_year.between'  => 'The year to copy from must be between 2000 and 2100.',
            'to_year.required'   => 'Choose the year to copy to.',
            'to_year.integer'    => 'The year to copy to must be a number.',
            'to_year.between'    => 'The year to copy to must be between 2000 and 2100.',
            'to_year.different'  => 'Choose a different year to copy to.',
        ];
    }
}