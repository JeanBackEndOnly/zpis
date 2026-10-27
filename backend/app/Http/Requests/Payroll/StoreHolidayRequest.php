<?php

namespace App\Http\Requests\Payroll;

use App\Models\Holiday;

/** POST /admin/holidays and POST /payroll/holidays : add a holiday (Admin and Payroll). */
class StoreHolidayRequest extends HolidayRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Holiday::class) === true;
    }
}