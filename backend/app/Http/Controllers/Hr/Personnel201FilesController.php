<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\Personnel201FileUpdateRequest;
use App\Http\Requests\Hr\Personnel201FilesRequest;
use App\Models\AuditLog;
use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * HR: employee 201 documents.
 * Upload, view, replace and remove with a reason (the file is archived, never erased).
 * HR works on Employee, Head and Payroll 201 files and on their own.
 * Protected documents (TOR, NBI, medical) can only be removed by an admin.
 * Every change is written to the audit log.
 */
class Personnel201FilesController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every 201 file action
    private const AUDIT_MODULE = '201_files';

    private const EMPLOYEE_RELATIONS = [
        'user:id,first_name,middle_name,last_name,suffix,email',
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'position:id,position_title',
    ];

    /**
     * GET /hr/personnel-201-files?search=&department_id=&page=
     * Employees (Employee, Head, Payroll) with the number of documents in their 201 file.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Personnel201File::class);

            $employees = EmployeeInformation::query()
                ->with([
                    'user:id,first_name,middle_name,last_name,suffix,email',
                    'department:id,department_name',
                    'unit_section:id,unit_section_name',
                    'position:id,position_title',
                ])
                // Replaced versions are history, they do not count as documents
                ->withCount(['personnel_files' => fn ($q) => $q->whereNull('replaced_by_id')])
                ->whereHas('user', fn ($u) => $u->whereIn('user_role', User::HR_MANAGEABLE_ROLES))
                ->when($request->filled('department_id'), function ($query) use ($request) {
                    $query->where('department_id', $request->department_id);
                })
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('employment_id', 'like', $search)
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->where('first_name', 'like', $search)
                                    ->orWhere('middle_name', 'like', $search)
                                    ->orWhere('last_name', 'like', $search);
                            });
                    });
                })
                ->orderBy('employment_id')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Employees retrieved successfully.',
                'data'    => $employees,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /hr/personnel-201-files/me
     * The signed-in HR user's own employee record, so they can open their own 201 file.
     */
    public function mine(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Personnel201File::class);

            $employee = EmployeeInformation::query()
                ->where('user_id', $request->user()->id)
                ->first(['id']);

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your Employment Details are not set up yet. Ask an admin to set them up for your account.',
                ], 404);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your 201 file was found.',
                'data'    => ['id' => $employee->id],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /hr/personnel-201-files/employee/{employee_information}
     * One employee and the current documents in their 201 file.
     */
    public function show(EmployeeInformation $employee_information): JsonResponse
    {
        try {
            $this->authorize('manageEmployee', [Personnel201File::class, $employee_information]);

            return response()->json([
                'status'  => 1,
                'message' => '201 file retrieved successfully.',
                'data'    => [
                    'employee' => $employee_information->load(self::EMPLOYEE_RELATIONS),
                    'files'    => $employee_information->personnel_files()
                        ->whereNull('replaced_by_id') // old versions stay in the database as history
                        ->orderByDesc('created_at')
                        ->orderByDesc('id')
                        ->get(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /hr/personnel-201-files/employee/{employee_information}
     * multipart/form-data: file_type, file_name (optional), file
     */
    public function store(Personnel201FilesRequest $request, EmployeeInformation $employee_information): JsonResponse
    {
        $path = null;

        try {
            $this->authorize('create', Personnel201File::class);
            $this->authorize('manageEmployee', [Personnel201File::class, $employee_information]);

            $upload = $request->file('file');
            $name = trim((string) $request->input('file_name'));

            if ($name === '') {
                $name = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME);
            }

            $path = $upload->store('personnel-201-files/' . $employee_information->id, 'local');
            $type = $request->input('file_type');

            $file = DB::transaction(function () use ($request, $employee_information, $name, $type, $path) {
                $file = $employee_information->personnel_files()->create([
                    'file_name'    => $name,
                    'file_type'    => $type,
                    'file'         => $path,
                    'uploaded_by'  => $request->user()->id,
                    'is_protected' => Personnel201File::isProtectedType($type),
                ]);

                $this->audit($request, 'uploaded', $file, [], [
                    'file_name' => $file->file_name,
                    'file_type' => $file->file_type,
                ]);

                return $file;
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been added to the 201 file.',
                'data'    => $file,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            // Do not leave an orphan file behind when saving fails
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return $this->serverError($e);
        }
    }

    /**
     * POST /hr/personnel-201-files/{personnel_file}
     * multipart/form-data: file_type, file_name, file (optional)
     * Without a file only the name / type change. With a file, the new file becomes the
     * current document and the old one is kept as version history (replaced_by_id).
     * (POST because PHP does not read multipart bodies sent with PUT)
     */
    public function update(Personnel201FileUpdateRequest $request, Personnel201File $personnel_file): JsonResponse
    {
        $newPath = null;

        try {
            $this->authorize('update', $personnel_file);

            if ($personnel_file->replaced_by_id !== null) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'This is an old version of a document and can no longer be edited.',
                ], 422);
            }

            $name = trim((string) $request->input('file_name'));
            $type = $request->input('file_type');

            // A protected document stays protected, even if its type is changed
            $protected = $personnel_file->is_protected || Personnel201File::isProtectedType($type);

            if ($request->hasFile('file')) {
                $newPath = $request->file('file')->store('personnel-201-files/' . $personnel_file->employee_id, 'local');

                $current = DB::transaction(function () use ($request, $personnel_file, $name, $type, $newPath, $protected) {
                    $new = Personnel201File::create([
                        'employee_id'  => $personnel_file->employee_id,
                        'file_name'    => $name,
                        'file_type'    => $type,
                        'file'         => $newPath,
                        'uploaded_by'  => $request->user()->id,
                        'is_protected' => $protected,
                    ]);

                    // The old row stays as history and points to the file that replaced it
                    $personnel_file->update(['replaced_by_id' => $new->id]);

                    $this->audit($request, 'replaced', $new, [
                        'file_name' => $personnel_file->file_name,
                        'file_type' => $personnel_file->file_type,
                    ], [
                        'file_name' => $new->file_name,
                        'file_type' => $new->file_type,
                    ]);

                    return $new;
                });

                $newPath = null; // saved: do not delete it in the catch block

                return response()->json([
                    'status'  => 1,
                    'message' => 'The file has been replaced. The previous version is kept as history.',
                    'data'    => $current,
                ]);
            }

            DB::transaction(function () use ($request, $personnel_file, $name, $type, $protected) {
                $personnel_file->fill([
                    'file_name'    => $name,
                    'file_type'    => $type,
                    'is_protected' => $protected,
                ]);

                $new = Arr::only($personnel_file->getDirty(), ['file_name', 'file_type']);
                $old = Arr::only($personnel_file->getOriginal(), array_keys($new));

                $personnel_file->save();

                $this->audit($request, 'updated', $personnel_file, $old, $new);
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been updated.',
                'data'    => $personnel_file->fresh(),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            // Do not leave an orphan file behind when saving fails
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }

            return $this->serverError($e);
        }
    }

    /**
     * GET /hr/personnel-201-files/{personnel_file}/download
     */
    public function download(Personnel201File $personnel_file)
    {
        try {
            $this->authorize('view', $personnel_file);

            if (! Storage::disk('local')->exists($personnel_file->file)) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'The file could not be found on the server.',
                ], 404);
            }

            return Storage::disk('local')->response($personnel_file->file);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /hr/personnel-201-files/{personnel_file}   body: { "reason": "..." }
     * Removes (archives) the document: the row is soft deleted with who removed it and why,
     * and the file stays on the server. Protected documents need an admin.
     */
    public function destroy(Request $request, Personnel201File $personnel_file): JsonResponse
    {
        try {
            // Can this HR user reach this employee's 201 file at all?
            $this->authorize('update', $personnel_file);

            if ($personnel_file->is_protected && ! $request->user()->isAdmin()) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Protected documents (contracts, TOR, NBI, medical) can only be removed by an admin.',
                ], 403);
            }

            $this->authorize('delete', $personnel_file);

            $data = $request->validate([
                'reason' => ['required', 'string', 'max:255'],
            ], [
                'reason.required' => 'Please give the reason for removing this file.',
            ]);

            DB::transaction(function () use ($request, $personnel_file, $data) {
                $personnel_file->forceFill([
                    'deleted_by'    => $request->user()->id,
                    'delete_reason' => $data['reason'],
                ])->save();

                $personnel_file->delete(); // soft delete: the file stays on the server

                $this->audit($request, 'removed', $personnel_file, [
                    'file_name' => $personnel_file->file_name,
                    'file_type' => $personnel_file->file_type,
                ], ['removed' => 'yes'], $data['reason']);
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been removed from the 201 file.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** Audit rows never contain the storage path, only the document name and type. */
    private function audit(Request $request, string $action, Personnel201File $file, array $old, array $new, ?string $reason = null): void
    {
        if ($new === []) {
            return;
        }

        $actor = $request->user();

        AuditLog::create([
            'user_id'        => $actor->id,
            'user_role'      => $actor->user_role,
            'action'         => $action,
            'module'         => self::AUDIT_MODULE,
            'auditable_type' => Personnel201File::class,
            'auditable_id'   => $file->getKey(),
            'old_values'     => $old ?: null,
            'new_values'     => $new,
            'reason'         => $reason,
            'is_override'    => $actor->isAdmin(),
            'ip_address'     => $request->ip(),
        ]);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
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