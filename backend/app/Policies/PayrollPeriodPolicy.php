<?php

namespace App\Policies;

use App\Models\PayrollPeriod;
use App\Models\User;

/**
 * Who may do what with a payroll period (role matrix, "Who can do what, side by side").
 *
 *  - Payroll prepares: create, open, compute, submit, close.
 *  - Admin decides: approve, reject, release, reopen. The approver can never be the person
 *    who prepared the run (four-eyes rule).
 *  - Everyone else (HR, Head, Employee, unknown roles) has no access to periods.
 *
 * This policy answers "may this ROLE do it". Whether the period is in the right STATUS for the
 * move is checked by PayrollPeriod::transitionTo().
 */
class PayrollPeriodPolicy
{
    // Payroll prepares, Admin reviews
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function view(User $user, PayrollPeriod $period): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    public function create(User $user): bool
    {
        return $user->isPayroll();
    }

    // Dates can only be changed before the run is computed
    public function update(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll()
            && in_array($period->status, [PayrollPeriod::STATUS_DRAFT, PayrollPeriod::STATUS_OPEN], true);
    }

    // Only a Draft that was never opened can be deleted
    public function delete(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll() && $period->status === PayrollPeriod::STATUS_DRAFT;
    }

    public function open(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll();
    }

    // Compute and recompute
    public function compute(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll();
    }

    // Payroll "requests" approval by submitting the run to Admin
    public function submit(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll();
    }

    public function approve(User $user, PayrollPeriod $period): bool
    {
        return $user->isAdmin() && ! $this->preparedBy($user, $period);
    }

    public function reject(User $user, PayrollPeriod $period): bool
    {
        return $user->isAdmin() && ! $this->preparedBy($user, $period);
    }

    public function release(User $user, PayrollPeriod $period): bool
    {
        return $user->isAdmin() && ! $this->preparedBy($user, $period);
    }

    // A released period is locked: only Admin can reopen it (with a logged reason)
    public function reopen(User $user, PayrollPeriod $period): bool
    {
        return $user->isAdmin();
    }

    public function close(User $user, PayrollPeriod $period): bool
    {
        return $user->isPayroll();
    }

    // Payroll reports: Payroll works with them, Admin reads them
    public function viewReports(User $user): bool
    {
        return $user->hasRole(User::ROLE_PAYROLL, User::ROLE_ADMIN);
    }

    /** True when this user created or submitted the run: they cannot approve it. */
    private function preparedBy(User $user, PayrollPeriod $period): bool
    {
        foreach ([$period->created_by, $period->submitted_by] as $preparer) {
            if ($preparer !== null && (int) $preparer === (int) $user->id) {
                return true;
            }
        }

        return false;
    }
}