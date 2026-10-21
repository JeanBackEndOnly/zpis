<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOwnEmploymentRequest;
use App\Models\EmployeeInformation;
use App\Support\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Account Settings > Employment Details for the signed-in Admin user.
 *
 * The admin edits their own government IDs and address. The organizational
 * part (employee ID, status, department, unit, position, date hired) is shown
 * read-only and is changed through Manage Employee Profile instead.
 *
 * GET /admin/account/employment
 * PUT /admin/account/employment
 */
class AccountEmploymentController extends Controller
{
    private const AUDIT_MODULE = 'employee_profile';

    private const EDITABLE = [
        'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no',
        'houseBlock', 'street', 'subdivision', 'barangay',
        'city_muntinlupa', 'province', 'zip_code',
    ];

    public function show(Request $request): JsonResponse
    {
        try {
            $employee = $this->ownRecord($request);

            if (! $employee) {
                return $this->notSetUp();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Employment details retrieved successfully.',
                'data'    => $this->payload($employee),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdateOwnEmploymentRequest $request): JsonResponse
    {
        try {
            $employee = $this->ownRecord($request);

            if (! $employee) {
                return $this->notSetUp();
            }

            $employee->fill(Arr::only($request->validated(), self::EDITABLE));
            $changes = $employee->getDirty();

            if ($changes) {
                $old = Arr::only($employee->getOriginal(), array_keys($changes));
                $employee->save();

                AuditTrail::record($request, self::AUDIT_MODULE, 'updated', $employee, $old, $changes);
            }

            return response()->json([
                'status'  => 1,
                'message' => $changes ? 'Your employment details have been updated.' : 'No changes were made.',
                'data'    => $this->payload($employee->fresh()),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** The signed-in user's own employee record (never someone else's). */
    private function ownRecord(Request $request): ?EmployeeInformation
    {
        return EmployeeInformation::query()
            ->with(['department', 'unit_section', 'position'])
            ->where('user_id', $request->user()->id)
            ->first();
    }

    private function payload(EmployeeInformation $employee): array
    {
        $employee->loadMissing(['department', 'unit_section', 'position']);

        return [
            // Read-only here
            'employment_id'     => $employee->employment_id,
            'employment_status' => $employee->employment_status,
            'date_hired'        => $employee->date_hired,
            'department'        => $employee->department?->department_name,
            'unit_section'      => $employee->unit_section?->unit_section_name,
            'position'          => $employee->position?->position_title,

            // Editable by the admin (own record)
            'sss_no'          => $employee->sss_no,
            'philhealth_no'   => $employee->philhealth_no,
            'pagibig_no'      => $employee->pagibig_no,
            'tin_no'          => $employee->tin_no,
            'houseBlock'      => $employee->houseBlock,
            'street'          => $employee->street,
            'subdivision'     => $employee->subdivision,
            'barangay'        => $employee->barangay,
            'city_muntinlupa' => $employee->city_muntinlupa,
            'province'        => $employee->province,
            'zip_code'        => $employee->zip_code,
        ];
    }

    private function notSetUp(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'Your employment details have not been set up yet. Please create your employee record first.',
        ], 404);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}