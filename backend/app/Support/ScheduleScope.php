<?php

namespace App\Support;

use App\Models\Department;
use App\Models\UnitSection;
use App\Models\User;

/**
 * Which departments / unit sections a user may create schedules for.
 * Head is an assignment: the user is the head_employee_id of the department or unit section.
 * (Admin follows the same rule as a head: "own department / unit only, as head assignment".)
 *
 * To scope by the admin's own employee department instead, change only this class.
 */
class ScheduleScope
{
    /** @var array<int, int> */
    private array $departmentIds = [];

    /** @var array<int, int> */
    private array $unitIds = [];

    /** @var array<int, array<string, mixed>> */
    private array $departments = [];

    /** @var array<int, array<string, mixed>> */
    private array $units = [];

    public function __construct(User $user)
    {
        $employeeId = $user->employee_information()->value('id');

        if (! $employeeId) {
            return;
        }

        $this->departments = Department::query()
            ->where('head_employee_id', $employeeId)
            ->orderBy('department_name')
            ->get(['id', 'department_name'])
            ->toArray();

        $this->units = UnitSection::query()
            ->where('head_employee_id', $employeeId)
            ->orderBy('unit_section_name')
            ->get(['id', 'department_id', 'unit_section_name'])
            ->toArray();

        $this->departmentIds = array_column($this->departments, 'id');
        $this->unitIds = array_column($this->units, 'id');
    }

    public function isEmpty(): bool
    {
        return $this->departmentIds === [] && $this->unitIds === [];
    }

    /**
     * Is an employee of this department / unit section inside the scope?
     */
    public function covers(?int $departmentId, ?int $unitSectionId): bool
    {
        if ($departmentId !== null && in_array($departmentId, $this->departmentIds, true)) {
            return true;
        }

        return $unitSectionId !== null && in_array($unitSectionId, $this->unitIds, true);
    }

    /**
     * @return array{departments: array<int, array<string, mixed>>, units: array<int, array<string, mixed>>}
     */
    public function summary(): array
    {
        return [
            'departments' => $this->departments,
            'units'       => $this->units,
        ];
    }
}