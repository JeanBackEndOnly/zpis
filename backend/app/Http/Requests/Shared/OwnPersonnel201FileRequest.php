<?php

namespace App\Http\Requests\Shared;

use App\Models\Personnel201File;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A Head or Employee adding a document to their OWN 201 file. Any document type may be added.
 */
class OwnPersonnel201FileRequest extends FormRequest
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
            'file_type' => ['required', Rule::in(Personnel201File::TYPES)],
            'file_name' => ['nullable', 'string', 'max:255'],
            'file'      => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'], // 5 MB
        ];
    }

    public function messages(): array
    {
        return [
            'file_type.required' => 'Please choose the type of document.',
            'file_type.in'       => 'Please choose a valid type of document.',
            'file.required'      => 'Please choose a file to upload.',
            'file.file'          => 'The upload must be a file.',
            'file.mimes'         => 'The file must be a PDF, JPG, PNG, DOC or DOCX file.',
            'file.max'           => 'The file may not be larger than 5 MB.',
            'file.uploaded'      => 'The file could not be uploaded. Make sure it is 5 MB or smaller.',
        ];
    }
}