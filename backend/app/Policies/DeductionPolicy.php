<?php

namespace App\Policies;

use App\Models\Deduction;
use App\Models\User;

/**
 * Deductions and loans: Payroll only (role matrix: "Add deductions and adjustments").
 * Admin, HR, Head and Employee have no access. An employee sees their loan balance
 * inside their own payslip.
 * A deduction is never deleted: it is cancelled, so the ledger stays complete.
 */
class DeductionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPayroll();
    }

    public function view(User $user, Deduction $deduction): bool
    {
        return $user->isPayroll();
    }

    public function create(User $user): bool
    {
        return $user->isPayroll();
    }

    public function update(User $user, Deduction $deduction): bool
    {
        return $user->isPayroll();
    }

    public function pause(User $user, Deduction $deduction): bool
    {
        return $user->isPayroll();
    }

    public function cancel(User $user, Deduction $deduction): bool
    {
        return $user->isPayroll();
    }

    public function delete(User $user, Deduction $deduction): bool
    {
        return false;
    }
}