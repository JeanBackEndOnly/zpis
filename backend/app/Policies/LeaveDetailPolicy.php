<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\LeaveDetail;
use App\Models\UnitSection;
use App\Models\User;

/**
 * Role-Permission Matrix
 *  - Admin:    view all leave; request and cancel their OWN leave. Admin does not approve,
 *              disapprove or void other people's leave (that is HR's job).
 *  - HR:       approve, disapprove, view, cancel/void with remark; request and cancel their own.
 *  - Everyone: request and cancel their own (pending: cancel; approved: request cancellation).
 *  - Head:     optional Endorse for requests of their OWN department / unit (head assignment).
 *              Endorsing is a recommendation only, HR still approves or disapproves.
 *  - Separation of duties: the owner of a request can never review it (or endorse it).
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

    // Head: may open a request that belongs to someone in the department / unit they head
    public function viewForEndorsement(User $user, LeaveDetail $leaveDetail): bool
    {
        return $this->headsEmployeeOf($user, $leaveDetail);
    }

    // Head: endorse a pending request that is not endorsed yet, never your own
    public function endorse(User $user, LeaveDetail $leaveDetail): bool
    {
        return $leaveDetail->leave_status === LeaveDetail::STATUS_PENDING
            && $leaveDetail->endorsed_by === null
            && $this->headsEmployeeOf($user, $leaveDetail);
    }

    // Head is an assignment: departments.head_employee_id / unit_section.head_employee_id
    private function headsEmployeeOf(User $user, LeaveDetail $leaveDetail): bool
    {
        if (! $user->isHead() || $this->owns($user, $leaveDetail)) {
            return false;
        }

        $headId = $user->employee_information()->value('id');
        $employee = $leaveDetail->employee_information;

        if (! $headId || ! $employee) {
            return false;
        }

        $headsUnit = $employee->unit_section_id
            && UnitSection::query()
                ->where('id', $employee->unit_section_id)
                ->where('head_employee_id', $headId)
                ->exists();

        $headsDepartment = $employee->department_id
            && Department::query()
                ->where('id', $employee->department_id)
                ->where('head_employee_id', $headId)
                ->exists();

        return $headsUnit || $headsDepartment;
    }

    // No hard delete for anybody: use cancel / void
    public function delete(User $user, LeaveDetail $leaveDetail): bool
    {
        return false;
    }
}