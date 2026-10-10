<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

/**
 * Role-Permission Matrix:
 *  - Admin: create, view, update and delete ALL announcements.
 *  - HR:    create, view; update and delete OWN only.
 *  - Head:  "Own" (exact actions still to be confirmed) - treated like HR.
 *  - Payroll / Employee: no management; they may only view.
 */
class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Announcement $announcement): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return in_array($user->user_role, ['admin', 'hr', 'head'], true);
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $this->manages($user, $announcement);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->manages($user, $announcement);
    }

    public function restore(User $user, Announcement $announcement): bool
    {
        return $user->user_role === 'admin';
    }

    public function forceDelete(User $user, Announcement $announcement): bool
    {
        return false; // archive only
    }

    /** Admin manages everything; HR / Head only the announcements they posted. */
    private function manages(User $user, Announcement $announcement): bool
    {
        if ($user->user_role === 'admin') {
            return true;
        }

        if (! in_array($user->user_role, ['hr', 'head'], true)) {
            return false;
        }

        $employeeId = $user->employee_information?->id;

        return $employeeId !== null && $employeeId === $announcement->employee_id;
    }
}