<?php

namespace App\Http\Requests\Employee;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Employee editing their OWN 201 file (Role-Permission Matrix: limited fields only).
 * Accepted: contact number, address and emergency contact.
 * Everything else (name, government IDs, department, position, status, salary...) is HR-only,
 * so it is never validated here and the controller ignores it even if it is sent.
 *
 * Payroll staff are normal employees, so the Payroll role uses the same limited form (step F1).
 */
class UpdateOwnPersonnelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_EMPLOYEE, User::ROLE_PAYROLL) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $phone = ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'];

        return [
            // Contact number (users.contact)
            'contact' => $phone,

            // Address
            'houseBlock'      => ['nullable', 'string', 'max:255'],
            'street'          => ['nullable', 'string', 'max:255'],
            'subdivision'     => ['nullable', 'string', 'max:255'],
            'barangay'        => ['nullable', 'string', 'max:255'],
            'city_muntinlupa' => ['nullable', 'string', 'max:255'],
            'province'        => ['nullable', 'string', 'max:255'],
            'zip_code'        => ['nullable', 'string', 'max:10'],

            // Emergency contact
            'emergency_contact_name'         => ['nullable', 'string', 'max:255'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:100'],
            'emergency_contact_number'       => $phone,
        ];
    }

    public function messages(): array
    {
        return [
            'contact.regex'                  => 'The contact number may only contain digits, spaces, +, - and ( ).',
            'emergency_contact_number.regex' => 'The emergency contact number may only contain digits, spaces, +, - and ( ).',
        ];
    }
}