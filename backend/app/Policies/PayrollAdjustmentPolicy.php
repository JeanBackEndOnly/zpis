<?php

namespace App\Policies;

use App\Models\PayrollAdjustment;
use App\Models\User;

/**
 * Payroll adjustments (step P4): one-time earnings, commissions, corrections, back pay.
 *
 * Payroll only (role matrix: "Add deductions and adjustments").
 * Admin, HR, Head and Employee have no access.
 * An adjustment is never deleted: it is cancelled, or reversed once its period is closed,
 * so the ledger stays complete.
 */
class PayrollAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPayroll();
    }

    public function view(User $user, PayrollAdjustment $adjustment): bool
    {
        return $user->isPayroll();
    }

    public function create(User $user): bool
    {
        return $user->isPayroll();
    }

    public function update(User $user, PayrollAdjustment $adjustment): bool
    {
        return $user->isPayroll();
    }

    public function cancel(User $user, PayrollAdjustment $adjustment): bool
    {
        return $user->isPayroll();
    }

    public function reverse(User $user, PayrollAdjustment $adjustment): bool
    {
        return $user->isPayroll();
    }

    public function delete(User $user, PayrollAdjustment $adjustment): bool
    {
        return false;
    }
}