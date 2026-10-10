<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\OvertimeDetail;
use App\Models\UnitSection;
use App\Models\User;

/**
 * Role-Permission Matrix (same rules as leave)
 *  - Admin:    view all overtime; file and cancel their OWN overtime. Admin does not approve,
 *              disapprove or void other people's overtime (that is HR's job).
 *  - HR:       approve, disapprove, void with remark; file and cancel their own.
 *  - Everyone: file and cancel their own pending request.
 *  - Head:     optional Endorse for requests of their OWN department / unit (head assignment).
 *              Endorsing is a recommendation only, HR still approves or disapproves.
 *  - Separation of duties: the owner of a request can never review it (or endorse it).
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

    // Head: may open a request that belongs to someone in the department / unit they head
    public function viewForEndorsement(User $user, OvertimeDetail $overtime): bool
    {
        return $this->headsEmployeeOf($user, $overtime);
    }

    // Head: endorse a pending request that is not endorsed yet, never your own
    public function endorse(User $user, OvertimeDetail $overtime): bool
    {
        return $overtime->overtime_status === OvertimeDetail::STATUS_PENDING
            && $overtime->endorsed_by === null
            && $this->headsEmployeeOf($user, $overtime);
    }

    // Head is an assignment: departments.head_employee_id / unit_section.head_employee_id
    private function headsEmployeeOf(User $user, OvertimeDetail $overtime): bool
    {
        if (! $user->isHead() || $this->owns($user, $overtime)) {
            return false;
        }

        $headId = $user->employee_information()->value('id');
        $employee = $overtime->employee_information;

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
    public function delete(User $user, OvertimeDetail $overtime): bool
    {
        return false;
    }
}