<?php

namespace App\Policies;

use App\Models\EmployeeSchedule;
use App\Models\User;

class EmployeeSchedulePolicy
{
    // Admin and HR can see every employee schedule
    private function view_all(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    // Only HR assigns schedules directly. An admin who heads a department / unit section
    // files a schedule request for HR to approve instead (ScheduleBatchPolicy).
    private function manage(User $user): bool
    {
        return $user->isHr();
    }

    public function viewAny(User $user): bool
    {
        return $this->view_all($user);
    }

    public function view(User $user, EmployeeSchedule $employeeSchedule): bool
    {
        return $this->view_all($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, EmployeeSchedule $employeeSchedule): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, EmployeeSchedule $employeeSchedule): bool
    {
        return $this->manage($user);
    }
}