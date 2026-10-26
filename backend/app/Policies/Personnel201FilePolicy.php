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

    /**
     * Can this user work on this employee's 201 file?
     * - Admin: every employee.
     * - HR: Employee, Head and Payroll staff, and their own file. Never the admin's file.
     */
    public function manageEmployee(User $user, EmployeeInformation $employee): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isHr()) {
            return false;
        }

        return $this->hrMayReach($user, $employee);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Personnel201File $file): bool
    {
        return $this->manageFile($user, $file);
    }

    // Head, Employee and Payroll: My 201 File. They may view / download documents of their OWN 201 file.
    public function viewOwn(User $user, Personnel201File $file): bool
    {
        return $this->ownsFile($user, $file);
    }

    // Head, Employee and Payroll: add a document to their OWN 201 file (any document type).
    // The controller always uses the signed-in user's own employee record.
    public function createOwn(User $user): bool
    {
        return $this->usesOwnFile($user);
    }

    // Head, Employee and Payroll: replace / edit their OWN document, only for the types they are allowed to
    // change (certification, training certificates, academic TOR / diploma, medical certificate).
    // Contracts and government IDs / NBI stay locked until HR changes them.
    public function updateOwn(User $user, Personnel201File $file): bool
    {
        return $this->ownsFile($user, $file)
            && $file->replaced_by_id === null
            && Personnel201File::isOwnEditableType($file->file_type);
    }

    // Head, Employee and Payroll: remove their OWN document, same rule as updateOwn
    public function deleteOwn(User $user, Personnel201File $file): bool
    {
        return $this->updateOwn($user, $file);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    // Edit details or replace the file (the old file is kept as version history)
    public function update(User $user, Personnel201File $file): bool
    {
        return $this->manageFile($user, $file);
    }

    // Remove with reason (archive). HR and Admin can remove any document, protected ones included.
    public function delete(User $user, Personnel201File $file): bool
    {
        return $this->manageFile($user, $file);
    }

    // Permanent purge (with a logged reason): admin only
    public function purge(User $user, Personnel201File $file): bool
    {
        return $user->isAdmin();
    }

    /** Admin: any file. HR: only files of employees HR is allowed to manage (never the admin's). */
    private function manageFile(User $user, Personnel201File $file): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isHr()) {
            return false;
        }

        return $this->hrMayReach($user, $file->employee_information);
    }

    private function hrMayReach(User $hr, ?EmployeeInformation $employee): bool
    {
        if ($employee === null || $employee->user_id === null) {
            return false;
        }

        if ((int) $employee->user_id === (int) $hr->id) {
            return true;
        }

        return in_array($employee->user?->user_role, User::HR_MANAGEABLE_ROLES, true);
    }

    // Roles that have a "My 201 File" page of their own: Head, Employee, and Payroll (a normal employee)
    private function usesOwnFile(User $user): bool
    {
        return $user->hasRole(User::ROLE_HEAD, User::ROLE_EMPLOYEE, User::ROLE_PAYROLL);
    }

    private function ownsFile(User $user, Personnel201File $file): bool
    {
        if (! $this->usesOwnFile($user)) {
            return false;
        }

        $owner = $file->employee_information?->user_id;

        return $owner !== null && (int) $owner === (int) $user->id;
    }
}