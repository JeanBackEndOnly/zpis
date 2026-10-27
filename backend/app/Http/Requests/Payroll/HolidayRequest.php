<?php

namespace App\Http\Requests\Payroll;

use App\Models\Holiday;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fields of one holiday. Shared by Store and Update.
 * Whether the date is free and not inside an approved period is checked by the HolidayCalendar service,
 * which answers with a clear message.
 */
abstract class HolidayRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'holiday_date'  => ['required', 'date_format:Y-m-d'],
            'name'          => ['required', 'string', 'max:100'],
            'type'          => ['required', 'string', Rule::in(Holiday::TYPES)],
            'scope'         => ['required', 'string', Rule::in([Holiday::SCOPE_ALL, Holiday::SCOPE_DEPARTMENT])],
            'department_id' => [
                'nullable',
                'required_if:scope,' . Holiday::SCOPE_DEPARTMENT,
                'integer',
                Rule::exists('departments', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'holiday_date.required'        => 'Choose the date of the holiday.',
            'holiday_date.date_format'     => 'The date must use the format YYYY-MM-DD.',
            'name.required'                => 'Enter the name of the holiday.',
            'type.in'                      => 'Choose regular, special non-working, special working or local.',
            'scope.in'                     => 'Choose all departments or one department.',
            'department_id.required_if'    => 'Choose the department this holiday is for.',
            'department_id.exists'         => 'The selected department does not exist.',
        ];
    }

    /**
     * The values to save, cleaned: the department is dropped when the holiday is for everyone.
     *
     * @return array{holiday_date: string, name: string, type: string, scope: string, department_id: int|null}
     */
    public function holidayData(): array
    {
        $scope = (string) $this->input('scope');

        return [
            'holiday_date'  => (string) $this->input('holiday_date'),
            'name'          => trim((string) $this->input('name')),
            'type'          => (string) $this->input('type'),
            'scope'         => $scope,
            'department_id' => $scope === Holiday::SCOPE_DEPARTMENT ? (int) $this->input('department_id') : null,
        ];
    }
}