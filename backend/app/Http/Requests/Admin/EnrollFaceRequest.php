<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EnrollFaceRequest extends FormRequest
{
    /**
     * Real permission checks are done by EmployeeInformationPolicy in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Expected body:
     * { "descriptors": [ [128 numbers], [128 numbers], [128 numbers] ], "consent": true }
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'descriptors'     => ['required', 'array', 'min:3', 'max:5'],
            'descriptors.*'   => ['required', 'array', 'size:128'],
            'descriptors.*.*' => ['required', 'numeric', 'between:-5,5'],
            'consent'         => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'descriptors.min'    => 'Please capture the face at least 3 times.',
            'descriptors.*.size' => 'A face capture is not valid. Please capture again.',
            'consent.accepted'   => 'The employee must agree to biometric enrollment first.',
        ];
    }
}