<?php

namespace App\Policies;

use App\Models\PayrollSetting;
use App\Models\User;

/**
 * Payroll settings: Admin only (role matrix: "Edit settings, tables and holidays").
 * Payroll, HR, Head and Employee have no access to the Payroll Settings screen.
 * The computation reads the settings through the PayrollSettings service, not through this policy.
 * A setting row is never deleted: history is kept.
 */
class PayrollSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, PayrollSetting $setting): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ?PayrollSetting $setting = null): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, PayrollSetting $setting): bool
    {
        return false;
    }
}