<?php

namespace App\Http\Requests\Payroll;

use App\Models\Holiday;

/** PUT /admin/holidays/{holiday} and PUT /payroll/holidays/{holiday} : edit a holiday (Admin and Payroll). */
class UpdateHolidayRequest extends HolidayRequest
{
    public function authorize(): bool
    {
        $holiday = $this->route('holiday');

        return $holiday instanceof Holiday && $this->user()?->can('update', $holiday) === true;
    }
}