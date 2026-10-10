<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Admin editing their OWN employment details (Account Settings).
 * Only self-service fields: government IDs and address.
 * Employee ID, status, department, unit, position, date hired and salary are
 * changed through Manage Employee Profile, so they are not accepted here.
 */
class UpdateOwnEmploymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Government IDs
            'sss_no'        => ['nullable', 'string', 'max:30'],
            'philhealth_no' => ['nullable', 'string', 'max:30'],
            'pagibig_no'    => ['nullable', 'string', 'max:30'],
            'tin_no'        => ['nullable', 'string', 'max:30'],

            // Address
            'houseBlock'      => ['nullable', 'string', 'max:255'],
            'street'          => ['nullable', 'string', 'max:255'],
            'subdivision'     => ['nullable', 'string', 'max:255'],
            'barangay'        => ['nullable', 'string', 'max:255'],
            'city_muntinlupa' => ['nullable', 'string', 'max:255'],
            'province'        => ['nullable', 'string', 'max:255'],
            'zip_code'        => ['nullable', 'string', 'max:10'],
        ];
    }
}