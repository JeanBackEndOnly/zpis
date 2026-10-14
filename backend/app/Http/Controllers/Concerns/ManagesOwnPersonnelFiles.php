<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\Shared\OwnPersonnel201FileRequest;
use App\Http\Requests\Shared\OwnPersonnel201FileUpdateRequest;
use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Documents in the signed-in Head's / Employee's OWN 201 file.
 *
 * - add:     any document type.
 * - view / download: all of their own documents.
 * - replace / edit / remove: only certification, training certificates, academic TOR / diploma
 *            and medical certificate (Personnel201FilePolicy::updateOwn / deleteOwn).
 *            Contracts and government IDs / NBI are locked until HR changes them.
 * The controller that uses this trait must use AuthorizesRequests.
 * Every change is written to the audit log (not an admin override: it is their own record).
 */
trait ManagesOwnPersonnelFiles
{
    // Value of audit_logs.module for every 201 file action
    private string $ownFilesAuditModule = '201_files';

    private string $ownFilesUserColumns = 'id,first_name,middle_name,last_name,suffix';

    /**
     * POST  multipart/form-data: file_type, file_name (optional), file
     * Adds a document to the signed-in user's OWN 201 file.
     */
    public function store(OwnPersonnel201FileRequest $request): JsonResponse
    {
        $path = null;

        try {
            $this->authorize('createOwn', Personnel201File::class);

            $employee = $this->ownEmployee($request);

            if (! $employee) {
                return $this->ownNotSetUp();
            }

            $upload = $request->file('file');
            $name = trim((string) $request->input('file_name'));

            if ($name === '') {
                $name = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME);
            }

            $type = $request->input('file_type');
            $path = $upload->store('personnel-201-files/' . $employee->id, 'local');

            $file = DB::transaction(function () use ($request, $employee, $name, $type, $path) {
                $file = $employee->personnel_files()->create([
                    'file_name'    => $name,
                    'file_type'    => $type,
                    'file'         => $path,
                    'uploaded_by'  => $request->user()->id,
                    'is_protected' => Personnel201File::isProtectedType($type),
                ]);

                AuditTrail::record(
                    $request, $this->ownFilesAuditModule, 'uploaded', $file, null,
                    [
                        'employee_id'  => $employee->id,
                        'file_name'    => $file->file_name,
                        'file_type'    => $file->file_type,
                        'format'       => $file->extension,
                        'is_protected' => $file->is_protected,
                    ],
                    null, false,
                );

                return $file;
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been added to your 201 file.',
                'data'    => $file,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->ownForbidden();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Do not leave an orphan file behind when saving fails
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return $this->ownServerError($e);
        }
    }

    /**
     * POST {personnel_file}  multipart/form-data: file_type, file_name, file (optional)
     * Without a file only the name / type change. With a file, the new file becomes the current
     * document and the old one is kept as version history (replaced_by_id).
     * (POST because PHP does not read multipart bodies sent with PUT)
     */
    public function replace(OwnPersonnel201FileUpdateRequest $request, Personnel201File $personnel_file): JsonResponse
    {
        $newPath = null;

        try {
            $this->authorize('updateOwn', $personnel_file);

            $name = trim((string) $request->input('file_name'));
            $type = $request->input('file_type');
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

                    AuditTrail::record(
                        $request, $this->ownFilesAuditModule, 'replaced', $new,
                        ['file_name' => $personnel_file->file_name, 'file_type' => $personnel_file->file_type],
                        ['file_name' => $new->file_name, 'file_type' => $new->file_type],
                        null, false,
                    );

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

                $new = array_intersect_key($personnel_file->getDirty(), array_flip(['file_name', 'file_type']));
                $old = array_intersect_key($personnel_file->getOriginal(), $new);

                $personnel_file->save();

                if ($new) {
                    AuditTrail::record(
                        $request, $this->ownFilesAuditModule, 'updated', $personnel_file, $old, $new, null, false,
                    );
                }
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been updated.',
                'data'    => $personnel_file->fresh(),
            ]);
        } catch (AuthorizationException $e) {
            return $this->ownForbidden('This document is locked. Please ask HR to change it.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Do not leave an orphan file behind when saving fails
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }

            return $this->ownServerError($e);
        }
    }

    /**
     * DELETE {personnel_file}   body: { "reason": "..." }
     * Removes (archives) one of the user's OWN documents: the row is soft deleted with who removed
     * it and why, and the file stays on the server.
     */
    public function destroy(Request $request, Personnel201File $personnel_file): JsonResponse
    {
        try {
            $this->authorize('deleteOwn', $personnel_file);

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

                AuditTrail::record(
                    $request, $this->ownFilesAuditModule, 'removed', $personnel_file,
                    ['file_name' => $personnel_file->file_name, 'file_type' => $personnel_file->file_type],
                    ['removed' => 'yes'], $data['reason'], false,
                );
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The file has been removed from your 201 file.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->ownForbidden('This document is locked. Please ask HR to remove it.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->ownServerError($e);
        }
    }

    /**
     * GET {personnel_file}/download
     * Only the user's own documents (current files and their older versions).
     * The route has no withTrashed(), so removed documents return 404.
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
            return $this->ownForbidden();
        } catch (\Throwable $e) {
            return $this->ownServerError($e);
        }
    }

    /** The signed-in user's own employee record (with the relations the page shows). */
    protected function ownEmployee(Request $request, bool $withRelations = false): ?EmployeeInformation
    {
        $query = EmployeeInformation::query()->where('user_id', $request->user()->id);

        if ($withRelations) {
            $query->with([
                'user:id,first_name,middle_name,last_name,suffix,email,contact',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
                'position:id,position_title',
            ]);
        }

        return $query->first();
    }

    /**
     * Current documents of an employee, each with its older versions ("versions", oldest first)
     * and "version_number". Removed (archived) documents are never included.
     *
     * @return Collection<int, Personnel201File>
     */
    protected function ownFilesWithVersions(EmployeeInformation $employee): Collection
    {
        $active = $employee->personnel_files()
            ->with('uploader:' . $this->ownFilesUserColumns)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // current document id => [rows that were replaced by it]
        $replaced = $active->whereNotNull('replaced_by_id')->groupBy('replaced_by_id');

        return $active->whereNull('replaced_by_id')->values()->map(function (Personnel201File $file) use ($replaced) {
            $versions = $this->ownVersionsOf($file, $replaced);

            $file->setAttribute('versions', $versions);
            $file->setAttribute('version_number', count($versions) + 1);

            return $file;
        });
    }

    /**
     * @param  Collection<int|string, Collection<int, Personnel201File>>  $replaced
     * @return array<int, Personnel201File>
     */
    private function ownVersionsOf(Personnel201File $file, Collection $replaced): array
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

    protected function ownNotSetUp(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'Your Employment Details are not set up yet. Ask HR to set them up for your account.',
        ], 404);
    }

    protected function ownForbidden(string $message = 'You are not authorized to perform this action.'): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $message,
        ], 403);
    }

    protected function ownServerError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}