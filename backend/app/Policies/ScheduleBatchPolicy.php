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

        return $this->ownedByHead($user, $scheduleBatch);
    }

    /**
     * Approve or reject a submitted schedule request.
     *
     * - Nobody reviews their own request (separation of duties).
     * - HR reviews requests from heads (and anyone who is not HR).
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

    // Heads create their schedule requests (the department / unit scope is checked in the controller)
    public function create(User $user): bool
    {
        return $user->isHead();
    }

    // A Head edits and resubmits their own request while it is a Draft or was Rejected
    public function update(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $this->ownedByHead($user, $scheduleBatch)
            && in_array($scheduleBatch->status, [ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_REJECTED], true);
    }

    // A Head can only discard their own Draft (nothing official has been created yet)
    public function delete(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $this->ownedByHead($user, $scheduleBatch)
            && $scheduleBatch->status === ScheduleBatch::STATUS_DRAFT;
    }

    private function ownedByHead(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $user->isHead() && $scheduleBatch->created_by === $user->id;
    }
}