<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\UpdateOwnPersonnelRequest;
use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Employee: My 201 File (Role-Permission Matrix: "Manage 201 files: Own, limited fields").
 *
 * An Employee can:
 *  - view their own record (government IDs and salary are never returned: HR-only),
 *  - edit ONLY the contact number, address and emergency contact,
 *  - view and download the documents HR keeps in their 201 file (read only).
 * Every change is written to the audit log (who, what, old value, new value, when).
 */
class Personnel201FileController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every 201 file action
    private const AUDIT_MODULE = '201_files';

    private const USER_COLUMNS = 'id,first_name,middle_name,last_name,suffix';

    // The employee_information columns an Employee may edit
    private const EDITABLE_EMPLOYEE_FIELDS = [
        'houseBlock', 'street', 'subdivision', 'barangay', 'city_muntinlupa', 'province', 'zip_code',
        'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number',
    ];

    /**
     * GET /employee/personnel-201-file
     */
    public function show(Request $request): JsonResponse
    {
        try {
            $employee = $this->ownRecord($request);

            if (! $employee) {
                return $this->notSetUp();
            }

            $files = $employee->personnel_files()
                ->whereNull('replaced_by_id') // current documents only (soft-deleted ones are excluded)
                ->with('uploader:' . self::USER_COLUMNS)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            return response()->json([
                'status'  => 1,
                'message' => 'Your 201 file was retrieved successfully.',
                'data'    => [
                    'employee' => $this->payload($employee),
                    'files'    => $files,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /employee/personnel-201-file
     * Updates the contact number, address and emergency contact of the signed-in Employee.
     */
    public function update(UpdateOwnPersonnelRequest $request): JsonResponse
    {
        try {
            $employee = $this->ownRecord($request);

            if (! $employee) {
                return $this->notSetUp();
            }

            $user = $request->user();
            $input = $request->validated();

            // Empty strings are stored as null
            $clean = fn ($value) => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);

            $old = [];
            $new = [];

            DB::transaction(function () use ($request, $employee, $user, $input, $clean, &$old, &$new) {
                if (array_key_exists('contact', $input)) {
                    $user->contact = $clean($input['contact']);

                    if ($user->isDirty('contact')) {
                        $old['contact'] = $user->getOriginal('contact');
                        $new['contact'] = $user->contact;
                        $user->save();
                    }
                }

                $fields = [];
                foreach (self::EDITABLE_EMPLOYEE_FIELDS as $field) {
                    if (array_key_exists($field, $input)) {
                        $fields[$field] = $clean($input[$field]);
                    }
                }

                $employee->fill($fields);

                foreach ($employee->getDirty() as $field => $value) {
                    $old[$field] = $employee->getOriginal($field);
                    $new[$field] = $value;
                }

                if ($employee->isDirty()) {
                    $employee->save();
                }

                // Own record, so this is not an admin override
                if ($new) {
                    AuditTrail::record(
                        $request, self::AUDIT_MODULE, 'updated', $employee, $old, $new, null, false,
                    );
                }
            });

            return response()->json([
                'status'  => 1,
                'message' => $new ? 'Your 201 file has been updated.' : 'No changes were made.',
                'data'    => $this->payload($this->ownRecord($request)),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /employee/personnel-201-file/{personnel_file}/download
     * Only the Employee's own documents. The route has no withTrashed(), so removed documents return 404.
     */
    public function download(Personnel201File $personnel_file)
    {
        try {
            $this->authorize('viewOwn', $personnel_file);

            if (! Storage::disk('local')->exists($personnel_file->file)) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'The file could not be found on the server.',
                ], 404);
            }

            return Storage::disk('local')->response($personnel_file->file);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'You are not authorized to perform this action.',
            ], 403);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    private function ownRecord(Request $request): ?EmployeeInformation
    {
        return EmployeeInformation::query()
            ->where('user_id', $request->user()->id)
            ->with([
                'user:id,first_name,middle_name,last_name,suffix,email,contact',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
            ])
            ->first();
    }

    /**
     * Only what an Employee may see. Government IDs (SSS, PhilHealth, Pag-IBIG, TIN) and salary
     * are sensitive and stay HR-only, so they are left out on purpose.
     *
     * @return array<string, mixed>
     */
    private function payload(EmployeeInformation $employee): array
    {
        return [
            'id'                => $employee->id,
            'user_id'           => $employee->user_id,
            'employment_id'     => $employee->employment_id,
            'employment_status' => $employee->employment_status,
            'date_hired'        => $employee->date_hired,
            'user'              => $employee->user,
            'department'        => $employee->department,
            'unit_section'      => $employee->unit_section,
            'position'          => $employee->position,

            // Editable fields
            'contact'         => $employee->user?->contact,
            'houseBlock'      => $employee->houseBlock,
            'street'          => $employee->street,
            'subdivision'     => $employee->subdivision,
            'barangay'        => $employee->barangay,
            'city_muntinlupa' => $employee->city_muntinlupa,
            'province'        => $employee->province,
            'zip_code'        => $employee->zip_code,
            'emergency_contact_name'         => $employee->emergency_contact_name,
            'emergency_contact_relationship' => $employee->emergency_contact_relationship,
            'emergency_contact_number'       => $employee->emergency_contact_number,
        ];
    }

    private function notSetUp(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'Your Employment Details are not set up yet. Ask HR to set them up for your account.',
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