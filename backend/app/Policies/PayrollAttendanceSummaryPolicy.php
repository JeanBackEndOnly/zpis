<?php

namespace App\Policies;

use App\Models\PayrollAttendanceSummary;
use App\Models\User;

/**
 * Authorization policy for PayrollAttendanceSummary (step P3).
 *
 * Payroll and Admin can view and compute summaries.
 * Other roles cannot access the payroll attendance summaries directly.
 */
class PayrollAttendanceSummaryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function view(User $user, PayrollAttendanceSummary $summary): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function update(User $user, PayrollAttendanceSummary $summary): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function delete(User $user, PayrollAttendanceSummary $summary): bool
    {
        return false;
    }
}