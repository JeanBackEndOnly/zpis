<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name'  => ['sometimes', 'required', 'string', 'max:255'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'last_name'   => ['sometimes', 'required', 'string', 'max:255'],
            'suffix'      => ['sometimes', 'nullable', 'string', 'max:10'],
            'email'       => [
                'sometimes', 'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->user()->id),
            ],
            'contact'     => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'The first name is required.',
            'last_name.required'  => 'The last name is required.',
            'email.unique'        => 'This email is already in use.',
            'contact.regex'       => 'The contact number may only contain digits, spaces, +, - and ( ).',
        ];
    }
}