<?php

namespace App\Policies;

use App\Models\PayrollDetail;
use App\Models\User;

/**
 * One employee's result inside a payroll period.
 * Payroll works on it, Admin reviews it. A result is never deleted.
 *
 * An employee reads their OWN pay through the Payslip page (payslip policy, step P7), never through this.
 */
class PayrollDetailPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function view(User $user, PayrollDetail $detail): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function update(User $user, PayrollDetail $detail): bool
    {
        return $user->isPayroll();
    }

    // Hold or exclude an employee from the run (reason required)
    public function hold(User $user, PayrollDetail $detail): bool
    {
        return $user->isPayroll();
    }

    // Results are kept for the record: recompute instead of delete
    public function delete(User $user, PayrollDetail $detail): bool
    {
        return false;
    }
}