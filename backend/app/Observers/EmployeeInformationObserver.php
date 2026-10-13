<?php

namespace App\Observers;

use App\Models\EmployeeInformation;
use App\Models\LeaveCredit;

/**
 * Gives a new employee their leave credits automatically (every role: admin, HR,
 * payroll, head and employee). It runs when the Employment Details are saved for the first time.
 * The yearly top-up afterwards (credits add up each year) is done by "leave:grant-yearly-credits".
 */
class EmployeeInformationObserver
{
    public function created(EmployeeInformation $employee): void
    {
        $year = (int) now()->year;

        foreach (LeaveCredit::YEARLY_ALLOWANCE as $type => $days) {
            LeaveCredit::firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type' => $type],
                ['used' => 0, 'remaining' => $days, 'credit_year' => $year]
            );
        }
    }
}