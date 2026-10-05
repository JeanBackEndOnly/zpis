<?php

namespace App\Http\Requests\Admin;

use App\Models\Department;
use App\Models\EmployeeInformation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    /**
     * Real permission checks are done by DepartmentPolicy in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // On update, the route parameter is the Department model (route model binding)
        $department = $this->route('department');
        $departmentId = $department instanceof Department ? $department->id : $department;

        // PATCH = partial update, POST/PUT = full payload
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'department_name' => [
                $presence,
                'string',
                'max:255',
                // Archived (soft deleted) departments do not block the name
                Rule::unique('departments', 'department_name')
                    ->whereNull('deleted_at')
                    ->ignore($departmentId),
            ],
            'department_code' => [
                $presence,
                'string',
                'max:50',
                Rule::unique('departments', 'department_code')
                    ->whereNull('deleted_at')
                    ->ignore($departmentId),
            ],
            'organization' => ['nullable', 'string', 'max:255'],
            'head_employee_id' => [
                'nullable',
                'integer',
                Rule::exists('employee_information', 'id')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, Closure $fail) use ($department) {
                    if (! $department instanceof Department) {
                        $fail('Save the department first, then assign a head from its employees.');

                        return;
                    }

                    $belongs = EmployeeInformation::query()
                        ->where('id', $value)
                        ->where('department_id', $department->id)
                        ->exists();

                    if (! $belongs) {
                        $fail('The head must be an employee of this department.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'department_name.required' => 'The department name is required.',
            'department_name.unique'   => 'This department already exists.',
            'department_code.required' => 'The department code is required.',
            'department_code.unique'   => 'This department code is already in use.',
            'head_employee_id.exists'  => 'The selected head does not exist.',
        ];
    }
}