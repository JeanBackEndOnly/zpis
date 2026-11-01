<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;

/**
 * Role-Permission Matrix
 *  - Admin: View Logs, DTR by date range (view only: attendance is edited by HR).
 *  - HR:    View Logs, DTR; edit for personal reasons / biometric bugs (remark required, logged).
 */
class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function view(User $user, Attendance $attendance): bool
    {
        return $this->viewAny($user);
    }

    // Admin cannot create, edit or remove attendance. Nobody hard deletes it.
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return $user->isHr();
    }

    // Inside an approved payroll period only Admin may change attendance, with a reason (step H3)
    public function override(User $user, Attendance $attendance): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Attendance $attendance): bool
    {
        return false;
    }
}