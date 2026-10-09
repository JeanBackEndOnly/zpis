<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Removing (archiving) or purging a 201 document always needs a reason.
 */
class Personnel201FileRemoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the controller authorizes through Personnel201FilePolicy
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Please enter the reason.',
            'reason.min'      => 'The reason must be at least 5 characters.',
            'reason.max'      => 'The reason may not be longer than 255 characters.',
        ];
    }
}