<?php

namespace App\Http\Requests\Payroll;

use App\Models\Payslip;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /payroll/payslips/{payslip}/reissue : make the file of a released payslip again. A reason is required. */
class ReissuePayslipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $payslip = $this->route('payslip');

        return $payslip instanceof Payslip && $this->user()?->can('reissue', $payslip) === true;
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
}