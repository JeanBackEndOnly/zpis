<?php

namespace App\Policies;

use App\Models\Holiday;
use App\Models\User;

/**
 * The holiday calendar is shared by Admin and Payroll (role matrix: "Edit settings, tables and
 * holidays": Admin yes, Payroll "Holidays only"). HR, Head and Employee have no access to it.
 * Whether a date can still change (not inside an approved period) is checked by the HolidayCalendar service.
 */
class HolidayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function view(User $user, Holiday $holiday): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function update(User $user, Holiday $holiday): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function delete(User $user, Holiday $holiday): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    // Copy last year's list
    public function copy(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }
}