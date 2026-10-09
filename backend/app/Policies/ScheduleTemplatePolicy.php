<?php

namespace App\Policies;

use App\Models\ScheduleTemplate;
use App\Models\User;

/**
 * Admin: view only. HR: full CRUD on schedule templates.
 */
class ScheduleTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function view(User $user, ScheduleTemplate $schedule_template): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function create(User $user): bool
    {
        return $user->isHr();
    }

    public function update(User $user, ScheduleTemplate $schedule_template): bool
    {
        return $user->isHr();
    }

    public function delete(User $user, ScheduleTemplate $schedule_template): bool
    {
        return $user->isHr();
    }
}