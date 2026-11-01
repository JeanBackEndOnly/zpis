<?php

namespace App\Support\Payroll;

use App\Models\EmployeeInformation;
use App\Models\User;

/** One way to write a person's name on the payroll screens. */
final class PersonName
{
    public static function user(?User $user): string
    {
        return $user
            ? implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name, $user->suffix]))
            : 'Unknown user';
    }

    public static function employee(?EmployeeInformation $employee): string
    {
        return $employee?->user ? self::user($employee->user) : 'Unknown employee';
    }
}