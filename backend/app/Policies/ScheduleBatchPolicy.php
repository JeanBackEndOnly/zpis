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

    public function view(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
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

    // Heads create and submit their requests (not part of the admin screens)
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return false;
    }

    public function delete(User $user, ScheduleBatch $scheduleBatch): bool
    {
        return false;
    }
}