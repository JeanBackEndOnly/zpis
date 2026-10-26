<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The dates of one payroll period. Shared by Store and Update.
 * Rules (step P2): no overlap with another period, pay date not before the period end.
 */
abstract class PayrollPeriodDatesRequest extends FormRequest
{
    // A period is at most this many days long (a month, with some room)
    public const MAX_DAYS = 35;

    /** The period being edited (ignored by the overlap check), or null when creating. */
    abstract protected function ignoredPeriodId(): ?int;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period_type'  => ['required', 'string', Rule::in(PayrollPeriod::TYPES)],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end'   => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'pay_date'     => ['required', 'date_format:Y-m-d', 'after_or_equal:period_end'],
        ];
    }

    public function messages(): array
    {
        return [
            'period_type.in'            => 'Choose monthly, semi-monthly or weekly.',
            'period_start.date_format'  => 'The start date must use the format YYYY-MM-DD.',
            'period_end.date_format'    => 'The end date must use the format YYYY-MM-DD.',
            'period_end.after_or_equal' => 'The period end cannot be before the period start.',
            'pay_date.date_format'      => 'The pay date must use the format YYYY-MM-DD.',
            'pay_date.after_or_equal'   => 'The pay date cannot be before the period end.',
        ];
    }

    /**
     * Runs after the field rules, and only when they all passed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $start = Carbon::createFromFormat('Y-m-d', (string) $this->input('period_start'))->startOfDay();
                $end   = Carbon::createFromFormat('Y-m-d', (string) $this->input('period_end'))->startOfDay();

                if ($end->greaterThan($start->copy()->addDays(self::MAX_DAYS - 1))) {
                    $validator->errors()->add('period_end', 'A payroll period cannot be longer than ' . self::MAX_DAYS . ' days.');

                    return;
                }

                $overlap = PayrollPeriod::query()
                    ->when($this->ignoredPeriodId() !== null, fn ($q) => $q->whereKeyNot($this->ignoredPeriodId()))
                    ->whereDate('period_start', '<=', $end->toDateString())
                    ->whereDate('period_end', '>=', $start->toDateString())
                    ->first();

                if ($overlap) {
                    $validator->errors()->add(
                        'period_start',
                        'These dates overlap the payroll period of '
                        . $overlap->period_start->format('M j, Y') . ' to ' . $overlap->period_end->format('M j, Y') . '.'
                    );
                }
            },
        ];
    }
}