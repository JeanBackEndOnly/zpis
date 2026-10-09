<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Approving a schedule request: remark optional.
 * Rejecting it: remark required, so the head knows what to fix.
 */
class ScheduleBatchReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the controller authorizes through ScheduleBatchPolicy
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rejecting = str_ends_with((string) $this->route()?->getName(), 'reject');

        return [
            'remark' => [$rejecting ? 'required' : 'nullable', 'string', 'min:3', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'remark.required' => 'Please enter a remark so the requester knows what to fix.',
            'remark.min'      => 'The remark must be at least 3 characters.',
            'remark.max'      => 'The remark may not be longer than 255 characters.',
        ];
    }
}