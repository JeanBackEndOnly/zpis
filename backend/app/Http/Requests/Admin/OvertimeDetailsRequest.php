<?php

namespace App\Http\Requests\Admin;

use App\Models\OvertimeDetail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The "Request overtime" form.
 * The employee, the request date, the status and the number of hours are NOT sent by the
 * client: the server sets the first three and calculates the hours from the two times.
 */
class OvertimeDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the controller authorizes through OvertimeDetailPolicy
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'overtime_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . now()->subDays(OvertimeDetail::DAYS_BACK)->toDateString(),
                'before_or_equal:' . now()->addDays(OvertimeDetail::DAYS_FORWARD)->toDateString(),
            ],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time'   => ['required', 'date_format:H:i', 'different:start_time'],
            'reason'     => ['required', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['start_time', 'end_time'])) {
                    return;
                }

                $hours = OvertimeDetail::hoursBetween($this->start_time, $this->end_time);

                if ($hours < OvertimeDetail::MIN_HOURS || $hours > OvertimeDetail::MAX_HOURS) {
                    $validator->errors()->add(
                        'end_time',
                        'Overtime must be between 15 minutes and ' . OvertimeDetail::MAX_HOURS . ' hours.'
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'overtime_date.required'        => 'Please choose the overtime date.',
            'overtime_date.date_format'     => 'The overtime date is not valid.',
            'overtime_date.after_or_equal'  => 'The overtime date may not be more than ' . OvertimeDetail::DAYS_BACK . ' days in the past.',
            'overtime_date.before_or_equal' => 'The overtime date may not be more than ' . OvertimeDetail::DAYS_FORWARD . ' days ahead.',

            'start_time.required'    => 'Please enter the start time.',
            'start_time.date_format' => 'The start time is not valid.',
            'end_time.required'      => 'Please enter the end time.',
            'end_time.date_format'   => 'The end time is not valid.',
            'end_time.different'     => 'The end time must be different from the start time.',

            'reason.required' => 'Please tell HR why the overtime is needed.',
            'reason.max'      => 'The reason may not exceed 500 characters.',
        ];
    }
}