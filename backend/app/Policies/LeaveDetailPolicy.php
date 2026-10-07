<?php

namespace App\Policies;

use App\Models\LeaveDetail;
use App\Models\User;

/**
 * Role-Permission Matrix
 *  - Admin:    view all leave; request and cancel their OWN leave. Admin does not approve,
 *              disapprove or void other people's leave (that is HR's job).
 *  - HR:       approve, disapprove, view, cancel/void with remark; request and cancel their own.
 *  - Everyone: request and cancel their own (pending: cancel; approved: request cancellation).
 *  - Separation of duties: the owner of a request can never review it.
 */
class LeaveDetailPolicy
{
    private function owns(User $user, LeaveDetail $leaveDetail): bool
    {
        return (int) $leaveDetail->employee_information?->user_id === (int) $user->id;
    }

    // The all-employees list is for admin and HR
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    // Admin/HR can open any request, everybody else only their own
    public function view(User $user, LeaveDetail $leaveDetail): bool
    {
        return $this->viewAny($user) || $this->owns($user, $leaveDetail);
    }

    // Anyone with Employment Details saved files a request for themselves
    public function create(User $user): bool
    {
        return $user->employee_information()->exists();
    }

    // Approve / disapprove: HR only, never your own request
    public function approve(User $user, LeaveDetail $leaveDetail): bool
    {
        return $user->isHr() && ! $this->owns($user, $leaveDetail);
    }

    public function disapprove(User $user, LeaveDetail $leaveDetail): bool
    {
        return $this->approve($user, $leaveDetail);
    }

    // Void someone else's leave (restores credits): HR only, with a remark
    public function void(User $user, LeaveDetail $leaveDetail): bool
    {
        return $user->isHr() && ! $this->owns($user, $leaveDetail);
    }

    // Own request: cancel while pending, request cancellation once approved
    public function cancel(User $user, LeaveDetail $leaveDetail): bool
    {
        return $this->owns($user, $leaveDetail)
            && in_array($leaveDetail->leave_status, [
                LeaveDetail::STATUS_PENDING,
                LeaveDetail::STATUS_APPROVED,
            ], true);
    }

    // No hard delete for anybody: use cancel / void
    public function delete(User $user, LeaveDetail $leaveDetail): bool
    {
        return false;
    }
}