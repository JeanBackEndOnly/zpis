<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Http\Requests\Head\Personnel201FileRequest;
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
 * Head: My 201 File (Role-Permission Matrix: "Manage 201 files: Own").
 *
 * A Head can view, download and ADD documents in their OWN 201 file.
 * Replacing, editing and removing stay with HR and Admin (the file is the official record),
 * so a Head cannot overwrite or delete a document, not even one they uploaded.
 * Removed (archived) documents are never shown to a Head.
 * Every upload is written to the audit log.
 */
class Personnel201FileController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every 201 file action
    private const AUDIT_MODULE = '201_files';

    private const USER_COLUMNS = 'id,first_name,middle_name,last_name,suffix';

    /**
     * GET /head/personnel-201-file
     * The signed-in Head's own employee record, with every current document and
     * its version history ("versions", oldest first).
     */
    public function show(Request $request): JsonResponse
    {
        try {
            $employee = EmployeeInformation::query()
                ->where('user_id', $request->user()->id)
                ->with([
                    'user:id,first_name,middle_name,last_name,suffix,email',
                    'department:id,department_name',
                    'unit_section:id,unit_section_name',
                    'position:id,position_title',
                ])
                ->first();

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your Employment Details are not set up yet. Ask HR to set them up for your account.',
                ], 404);
            }

            // Soft-deleted (removed) documents are excluded automatically
            $active = $employee->personnel_files()
                ->with('uploader:' . self::USER_COLUMNS)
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

            return response()->json([
                'status'  => 1,
                'message' => 'Your 201 file was retrieved successfully.',
                'data'    => [
                    'employee' => $employee,
                    'files'    => $files,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /head/personnel-201-file
     * multipart/form-data: file_type, file_name (optional), file
     * Adds a document to the Head's OWN 201 file.
     */
    public function store(Personnel201FileRequest $request): JsonResponse
    {
        $path = null;

        try {
            $this->authorize('createOwn', Personnel201File::class);

            $employee = EmployeeInformation::query()
                ->where('user_id', $request->user()->id)
                ->first();

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your Employment Details are not set up yet. Ask HR to set them up for your account.',
                ], 404);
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

                // Own record, so this is not an admin override
                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'uploaded', $file, null,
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
     * GET /head/personnel-201-file/{personnel_file}/download
     * Only the Head's own documents (current files and their older versions).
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
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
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