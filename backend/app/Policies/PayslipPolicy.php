<?php

namespace App\Policies;

use App\Models\Payslip;
use App\Models\User;

/**
 * Who can open a payslip (step P7), following the role table of the payroll plan:
 *  - Employee and Head: their own payslip, only after release.
 *  - HR: their own and every employee's released payslip.
 *  - Admin and Payroll: their own and everybody's, drafts included.
 * Generating, reprinting and reissuing belong to Payroll only.
 */
class PayslipPolicy
{
    // Lists of everybody's payslips (All Payslips screens)
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function view(User $user, Payslip $payslip): bool
    {
        if (! $payslip->isReleased()) {
            return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
        }

        return $this->owns($user, $payslip) || $user->hasRole(User::ROLE_HR, User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function generate(User $user): bool
    {
        return $user->isPayroll();
    }

    public function reprint(User $user, Payslip $payslip): bool
    {
        return $user->isPayroll();
    }

    // Only a released payslip is made again; a draft is simply generated again
    public function reissue(User $user, Payslip $payslip): bool
    {
        return $user->isPayroll() && $payslip->isReleased();
    }

    public function owns(User $user, Payslip $payslip): bool
    {
        return $payslip->employee?->user_id === $user->id;
    }
}