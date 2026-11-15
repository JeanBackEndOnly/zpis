<?php

namespace App\Policies;

use App\Models\ScheduleBatch;
use App\Models\User;

class ScheduleBatchPolicy
{
    // Admin and HR can see every schedule request
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    // Admin and HR see every request; a Head sees only the ones they created
    public function view(User $user, ScheduleBatch $scheduleBatch): bool
    {
        if ($user->hasRole(User::ROLE_ADMIN, User::ROLE_HR)) {
            return true;
        }

        return $this->ownedByCreator($user, $scheduleBatch);
    }

    /**
     * Approve or reject a submitted schedule request.
     *
     * - Nobody reviews their own request (separation of duties).
     * - HR reviews requests from heads and from admins / payroll staff who head a department /
     *   unit (anyone who is not HR).
     * - Admin only steps in as the override for HR's OWN schedule.
     */
    public function review(User $user, ScheduleBatch $scheduleBatch): bool
    {
        if ($scheduleBatch->status !== ScheduleBatch::STATUS_SUBMITTED) {
            return false;
        }

        if ($scheduleBatch->created_by === $user->id) {
            return false;
        }

        $creatorIsHr = (bool) $scheduleBatch->creator?->isHr();

        if ($user->isAdmin()) {
            return $creatorIsHr;
        }

        if ($user->isHr()) {
            return ! $creatorIsHr;
        }

        return false;
    }

    // Heads, and admins / payroll staff who are assigned as head of a department / unit section,
    // create schedule requests for HR to approve (the department / unit scope is checked in the controller)
    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_HEAD, User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    // The creator edits and resubmits their own request while it is a Draft or was Rejected
    public function update(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $this->ownedByCreator($user, $scheduleBatch)
            && in_array($scheduleBatch->status, [ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_REJECTED], true);
    }

    // The creator can only discard their own Draft (nothing official has been created yet)
    public function delete(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $this->ownedByCreator($user, $scheduleBatch)
            && $scheduleBatch->status === ScheduleBatch::STATUS_DRAFT;
    }

    private function ownedByCreator(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $user->hasRole(User::ROLE_HEAD, User::ROLE_ADMIN, User::ROLE_PAYROLL) && $scheduleBatch->created_by === $user->id;
    }
}