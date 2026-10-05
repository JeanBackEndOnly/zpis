<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    /**
     * Admin and HR can list (HR is view-only, for dropdowns).
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function view(User $user, Department $department): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    /**
     * Only admin manages system setup.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Department $department): bool
    {
        return $user->isAdmin();
    }

    /**
     * "delete" archives the record (soft delete).
     */
    public function delete(User $user, Department $department): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user, Department $department): bool
    {
        return $user->isAdmin();
    }

    /**
     * Permanent deletion is not allowed for system setup records.
     */
    public function forceDelete(User $user, Department $department): bool
    {
        return false;
    }
}