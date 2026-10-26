<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of every "do something with this period" request (open, compute, submit, approve...).
 * The route parameter must be called {payroll_period}. The signed-in user must pass the
 * policy ability named by the child class, for example "approve".
 */
abstract class PayrollPeriodActionRequest extends FormRequest
{
    /** The PayrollPeriodPolicy method to check. */
    abstract protected function ability(): string;

    public function authorize(): bool
    {
        $period = $this->route('payroll_period');

        return $period instanceof PayrollPeriod
            && $this->user()?->can($this->ability(), $period) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}