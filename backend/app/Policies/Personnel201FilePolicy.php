<?php

namespace App\Policies;

use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Models\User;

class Personnel201FilePolicy
{
    // Admin and HR keep the employees' 201 files
    public function manage(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    /**
     * Whose 201 file can this user open?
     * Admin: everyone. HR: Employee, Head and Payroll accounts, plus their own 201 file.
     * Used as: $this->authorize('manageEmployee', [Personnel201File::class, $employee])
     */
    public function manageEmployee(User $user, EmployeeInformation $employee): bool
    {
        if (! $this->manage($user)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $owner = $employee->user;

        return $owner !== null
            && ($owner->is($user) || in_array($owner->user_role, User::HR_MANAGEABLE_ROLES, true));
    }

    public function view(User $user, Personnel201File $file): bool
    {
        return $this->reaches($user, $file);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Personnel201File $file): bool
    {
        return $this->reaches($user, $file);
    }

    // Protected documents (contracts, TOR, NBI, medical) can only be removed by an admin
    public function delete(User $user, Personnel201File $file): bool
    {
        return $this->reaches($user, $file) && ($user->isAdmin() || ! $file->is_protected);
    }

    private function reaches(User $user, Personnel201File $file): bool
    {
        if (! $this->manage($user)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        // withTrashed: the file of an archived employee record stays reachable for its history
        $employee = $file->employee_information()->withTrashed()->first();

        return $employee !== null && $this->manageEmployee($user, $employee);
    }
}