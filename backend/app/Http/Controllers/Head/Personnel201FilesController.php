<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Models\EmployeeInformation;
use App\Models\Personnel201File;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Head > My 201 File (Role-Permission Matrix: "Own").
 *
 * A Head only VIEWS and downloads the current documents of their OWN 201 file.
 * HR and admin keep the 201 files (upload, replace, remove), so there is no write route here.
 *
 * GET /head/personnel-201-files/me
 * GET /head/personnel-201-files/{personnel_file}/download
 */
class Personnel201FilesController extends Controller
{
    private const EMPLOYEE_RELATIONS = [
        'user:id,first_name,middle_name,last_name,suffix,email',
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'position:id,position_title',
    ];

    /**
     * The signed-in Head's employee record and the current documents in their own 201 file.
     */
    public function mine(Request $request): JsonResponse
    {
        try {
            $employee = EmployeeInformation::query()
                ->with(self::EMPLOYEE_RELATIONS)
                ->where('user_id', $request->user()->id)
                ->first();

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your Employment Details are not set up yet. Please contact HR or an administrator.',
                ], 404);
            }

            $files = $employee->personnel_files()
                ->whereNull('replaced_by_id') // older versions stay in the database as history
                ->with('uploader:id,first_name,middle_name,last_name,suffix')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            return response()->json([
                'status'  => 1,
                'message' => 'Your 201 file retrieved successfully.',
                'data'    => [
                    'employee' => $employee,
                    'files'    => $files,
                    'removed'  => [],
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Download one of the Head's OWN current documents.
     */
    public function download(Request $request, Personnel201File $personnel_file)
    {
        try {
            $ownerId = EmployeeInformation::query()
                ->where('user_id', $request->user()->id)
                ->value('id');

            if (! $ownerId || (int) $personnel_file->employee_id !== (int) $ownerId) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            if (! Storage::disk('local')->exists($personnel_file->file)) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'The file could not be found on the server.',
                ], 404);
            }

            return Storage::disk('local')->response($personnel_file->file);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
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