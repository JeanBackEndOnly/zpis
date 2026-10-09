<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personnel201FileRemoveRequest;
use App\Http\Requests\Admin\Personnel201FilesRequest;
use App\Http\Requests\Admin\Personnel201FileUpdateRequest;
use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Admin: the 201 files of every employee.
 *
 * - Remove = archive (soft delete) with a required reason. The file stays on disk.
 * - Replace = the old file is kept as version history (replaced_by_id), never overwritten.
 * - Purge   = permanent delete with a required, logged reason (admin only).
 * - Protected documents (contracts, TOR, NBI, medical) can only be removed by an admin.
 */
class Personnel201FilesController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every action on this page
    private const AUDIT_MODULE = '201_files';

    private const EMPLOYEE_RELATIONS = [
        'user:id,first_name,middle_name,last_name,suffix,email',
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'position:id,position_title',
    ];

    private const USER_COLUMNS = 'id,first_name,middle_name,last_name,suffix';

    /**
     * GET /admin/personnel-201-files?search=&department_id=&page=
     * Every employee with the number of current documents in their 201 file.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Personnel201File::class);

            $employees = EmployeeInformation::query()
                ->with(self::EMPLOYEE_RELATIONS)
                // Old versions and removed documents are not counted
                ->withCount(['personnel_files' => fn ($q) => $q->whereNull('replaced_by_id')])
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
     * GET /admin/personnel-201-files/me
     * The signed-in admin's own employee record, so they can open and manage their own 201 file.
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
                    'message' => 'Your Employment Details are not set up yet. Save them from your employee profile first.',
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
     * GET /admin/personnel-201-files/employee/{employee_information}
     * One employee with:
     *   files   = current documents, each with its version history ("versions", oldest first)
     *   removed = removed (archived) documents, newest first
     */
    public function show(EmployeeInformation $employee_information): JsonResponse
    {
        try {
            $this->authorize('viewAny', Personnel201File::class);

            $uploader = 'uploader:' . self::USER_COLUMNS;

            $active = $employee_information->personnel_files()
                ->with($uploader)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            // old version id => [rows that were replaced by it]
            $replaced = $active->whereNotNull('replaced_by_id')->groupBy('replaced_by_id');

            $files = $active->whereNull('replaced_by_id')->values()->map(function (Personnel201File $file) use ($replaced) {
                $versions = $this->versionsOf($file, $replaced);

                $file->setAttribute('versions', $versions);
                $file->setAttribute('version_number', count($versions) + 1);

                return $file;
            });

            $removed = $employee_information->personnel_files()
                ->onlyTrashed()
                ->whereNull('replaced_by_id')
                ->with(['remover:' . self::USER_COLUMNS, $uploader])
                ->orderByDesc('deleted_at')
                ->get();

            return response()->json([
                'status'  => 1,
                'message' => '201 file retrieved successfully.',
                'data'    => [
                    'employee' => $employee_information->load(self::EMPLOYEE_RELATIONS),
                    'files'    => $files,
                    'removed'  => $removed,
                ],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /admin/personnel-201-files/employee/{employee_information}
     * multipart/form-data: file_type, file_name (optional), file
     */
    public function store(Personnel201FilesRequest $request, EmployeeInformation $employee_information): JsonResponse
    {
        $path = null;

        try {
            $this->authorize('create', Personnel201File::class);

            $upload = $request->file('file');
            $name = trim((string) $request->input('file_name'));

            if ($name === '') {
                $name = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME);
            }

            $path = $upload->store('personnel-201-files/' . $employee_information->id, 'local');

            $file = DB::transaction(function () use ($request, $employee_information, $name, $path) {
                $file = $employee_information->personnel_files()->create([
                    'file_name'    => $name,
                    'file_type'    => $request->input('file_type'),
                    'file'         => $path,
                    'uploaded_by'  => $request->user()->id,
                    'is_protected' => Personnel201File::isProtectedType($request->input('file_type')),
                ]);

                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'uploaded', $file, null,
                    $this->snapshot($file, $employee_information->id),
                    null, true,
                );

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
     * POST /admin/personnel-201-files/{personnel_file}
     * multipart/form-data: file_type, file_name, file (optional)
     * (POST because PHP does not read multipart bodies sent with PUT)
     *
     * Without "file": only the name / type change.
     * With "file":    a new version is created. The old file is kept as version history.
     */
    public function update(Personnel201FileUpdateRequest $request, Personnel201File $personnel_file): JsonResponse
    {
        $newPath = null;

        try {
            $this->authorize('update', $personnel_file);

            if ($personnel_file->replaced_by_id !== null) {
                return $this->unprocessable('This is an older version. Open the current version to change it.');
            }

            $name = trim((string) $request->input('file_name'));
            $type = $request->input('file_type');

            // Replace the file: keep the old row + file as history
            if ($request->hasFile('file')) {
                $newPath = $request->file('file')->store('personnel-201-files/' . $personnel_file->employee_id, 'local');

                $current = DB::transaction(function () use ($request, $personnel_file, $name, $type, $newPath) {
                    $new = Personnel201File::create([
                        'employee_id'  => $personnel_file->employee_id,
                        'file_name'    => $name,
                        'file_type'    => $type,
                        'file'         => $newPath,
                        'uploaded_by'  => $request->user()->id,
                        'is_protected' => $personnel_file->is_protected || Personnel201File::isProtectedType($type),
                    ]);

                    $personnel_file->update(['replaced_by_id' => $new->id]);

                    AuditTrail::record(
                        $request, self::AUDIT_MODULE, 'replaced', $new,
                        $this->snapshot($personnel_file),
                        $this->snapshot($new) + ['replaces_file_id' => $personnel_file->id],
                        null, true,
                    );

                    return $new;
                });

                $newPath = null; // saved, so it must not be cleaned up

                return response()->json([
                    'status'  => 1,
                    'message' => 'The file has been replaced. The previous file is kept as version history.',
                    'data'    => $current,
                ]);
            }

            // Details only
            $old = $this->snapshot($personnel_file);

            $personnel_file->file_name = $name;
            $personnel_file->file_type = $type;
            $personnel_file->is_protected = $personnel_file->is_protected || Personnel201File::isProtectedType($type);

            $dirty = $personnel_file->getDirty();

            if ($dirty) {
                DB::transaction(function () use ($request, $personnel_file, $old) {
                    $personnel_file->save();

                    AuditTrail::record(
                        $request, self::AUDIT_MODULE, 'updated', $personnel_file,
                        $old, $this->snapshot($personnel_file), null, true,
                    );
                });
            }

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
     * GET /admin/personnel-201-files/{personnel_file}/download
     * (the route uses withTrashed(), so removed documents and old versions can be downloaded too)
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
     * DELETE /admin/personnel-201-files/{personnel_file}   body: { reason }
     * Removes the document (archive). The file and its version history stay on disk.
     * Admin can also remove protected documents.
     */
    public function destroy(Personnel201FileRemoveRequest $request, Personnel201File $personnel_file): JsonResponse
    {
        try {
            $this->authorize('delete', $personnel_file);

            if ($personnel_file->replaced_by_id !== null) {
                return $this->unprocessable('This is an older version. Remove the current version instead.');
            }

            $reason = trim((string) $request->input('reason'));
            $user = $request->user();

            DB::transaction(function () use ($request, $personnel_file, $reason, $user) {
                // Removing a document removes its whole version history with it
                foreach ($this->chain($personnel_file) as $row) {
                    if ($row->trashed()) {
                        continue;
                    }

                    $row->forceFill([
                        'deleted_by'    => $user->id,
                        'delete_reason' => $reason,
                    ])->save();

                    $row->delete(); // soft delete
                }

                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'removed', $personnel_file,
                    $this->snapshot($personnel_file), null, $reason, true,
                );
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been removed. A copy is kept in the archive.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /admin/personnel-201-files/{personnel_file}/purge   body: { reason }
     * Permanently deletes the document, its version history and the files on disk.
     * Admin only. The audit entry is written first and keeps the reason.
     */
    public function purge(Personnel201FileRemoveRequest $request, Personnel201File $personnel_file): JsonResponse
    {
        try {
            $this->authorize('purge', $personnel_file);

            if ($personnel_file->replaced_by_id !== null) {
                return $this->unprocessable('This is an older version. Purge the current version instead.');
            }

            $reason = trim((string) $request->input('reason'));
            $paths = [];

            DB::transaction(function () use ($request, $personnel_file, $reason, &$paths) {
                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'purged', $personnel_file,
                    $this->snapshot($personnel_file), null, $reason, true,
                );

                foreach ($this->chain($personnel_file) as $row) {
                    $paths[] = $row->file;
                    $row->forceDelete();
                }
            });

            // Only delete the files once the database rows are really gone
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been permanently deleted.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * The document and every older version (including removed rows), newest first.
     *
     * @return Collection<int, Personnel201File>
     */
    private function chain(Personnel201File $head): Collection
    {
        $rows = collect([$head]);
        $ids = [$head->id];

        while ($ids) {
            $older = Personnel201File::withTrashed()->whereIn('replaced_by_id', $ids)->get();
            $rows = $rows->merge($older);
            $ids = $older->pluck('id')->all();
        }

        return $rows;
    }

    /**
     * Older versions of a current document, oldest first.
     *
     * @param  Collection<int|string, Collection<int, Personnel201File>>  $replaced
     * @return array<int, Personnel201File>
     */
    private function versionsOf(Personnel201File $file, Collection $replaced): array
    {
        $versions = [];
        $ids = [$file->id];

        while ($ids) {
            $next = [];

            foreach ($ids as $id) {
                foreach ($replaced->get($id, collect()) as $old) {
                    $versions[] = $old;
                    $next[] = $old->id;
                }
            }

            $ids = $next;
        }

        return array_reverse($versions);
    }

    /**
     * The values that are written to the audit log (never the storage path).
     *
     * @return array<string, mixed>
     */
    private function snapshot(Personnel201File $file, ?int $employeeId = null): array
    {
        return [
            'employee_id'  => $employeeId ?? $file->employee_id,
            'file_name'    => $file->file_name,
            'file_type'    => $file->file_type,
            'format'       => $file->extension,
            'is_protected' => $file->is_protected,
        ];
    }

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $message,
        ], 422);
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