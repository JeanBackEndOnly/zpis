<?php

namespace App\Policies;

use App\Models\EmployeePayProfile;
use App\Models\User;

/**
 * Pay profiles (step P1).
 *
 * Payroll maintains them. Admin can look at them. HR, Head and Employee have no access.
 * The salary is NOT part of this: Admin and HR change it from the employee profile, Payroll only sees
 * the rate history here (role matrix: "Change salary in the employee profile": Payroll "No (view only)").
 *
 * "manage" is the class-level check used by the controller and the form request:
 *   $user->can('manage', EmployeePayProfile::class)
 */
class EmployeePayProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function view(User $user, EmployeePayProfile $profile): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function manage(User $user): bool
    {
        return $user->isPayroll();
    }

    public function update(User $user, EmployeePayProfile $profile): bool
    {
        return $user->isPayroll();
    }

    // Profiles are kept for the record: they are never deleted
    public function delete(User $user, EmployeePayProfile $profile): bool
    {
        return false;
    }
}