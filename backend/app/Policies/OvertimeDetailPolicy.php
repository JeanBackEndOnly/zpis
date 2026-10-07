<?php

namespace App\Policies;

use App\Models\OvertimeDetail;
use App\Models\User;

/**
 * Role-Permission Matrix (same rules as leave)
 *  - Admin:    view all overtime; file and cancel their OWN overtime. Admin does not approve,
 *              disapprove or void other people's overtime (that is HR's job).
 *  - HR:       approve, disapprove, void with remark; file and cancel their own.
 *  - Everyone: file and cancel their own pending request.
 *  - Separation of duties: the owner of a request can never review it.
 */
class OvertimeDetailPolicy
{
    private function owns(User $user, OvertimeDetail $overtime): bool
    {
        return (int) $overtime->employee_information?->user_id === (int) $user->id;
    }

    // The all-employees list is for admin and HR
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    // Admin/HR can open any request, everybody else only their own
    public function view(User $user, OvertimeDetail $overtime): bool
    {
        return $this->viewAny($user) || $this->owns($user, $overtime);
    }

    // Anyone with Employment Details saved files a request for themselves
    public function create(User $user): bool
    {
        return $user->employee_information()->exists();
    }

    // Approve / disapprove: HR only, never your own request
    public function approve(User $user, OvertimeDetail $overtime): bool
    {
        return $user->isHr() && ! $this->owns($user, $overtime);
    }

    public function disapprove(User $user, OvertimeDetail $overtime): bool
    {
        return $this->approve($user, $overtime);
    }

    // Void someone else's overtime: HR only, with a remark
    public function void(User $user, OvertimeDetail $overtime): bool
    {
        return $user->isHr() && ! $this->owns($user, $overtime);
    }

    // Own request: cancel while it is still pending
    public function cancel(User $user, OvertimeDetail $overtime): bool
    {
        return $this->owns($user, $overtime)
            && $overtime->overtime_status === OvertimeDetail::STATUS_PENDING;
    }

    // No hard delete for anybody: use cancel / void
    public function delete(User $user, OvertimeDetail $overtime): bool
    {
        return false;
    }
}