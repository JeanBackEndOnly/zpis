<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EnrollFingerprintRequest extends FormRequest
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
     * { "samples": ["<base64 PNG>", "<base64 PNG>", "<base64 PNG>"], "consent": true }
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'samples'   => ['required', 'array', 'min:3', 'max:5'],
            'samples.*' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:800000'],
            'consent'   => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'samples.min'      => 'Please scan the finger at least 3 times.',
            'samples.*.regex'  => 'A fingerprint scan is not valid. Please scan again.',
            'consent.accepted' => 'The employee must agree to biometric enrollment first.',
        ];
    }
}