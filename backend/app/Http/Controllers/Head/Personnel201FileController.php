<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Concerns\ManagesOwnPersonnelFiles;
use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Head: My 201 File (Role-Permission Matrix: "Manage 201 files: Own").
 *
 * A Head can view, download and ADD documents of any type in their OWN 201 file, and can
 * replace, edit or remove certification, training certificates, academic TOR / diploma and
 * medical certificate documents. Contracts and government IDs / NBI are locked: only HR and
 * Admin can change or remove them.
 * Removed (archived) documents are never shown to a Head.
 * Every change is written to the audit log.
 *
 * store / replace / destroy / download live in ManagesOwnPersonnelFiles (shared with Employee).
 */
class Personnel201FileController extends Controller
{
    use AuthorizesRequests;
    use ManagesOwnPersonnelFiles;

    /**
     * GET /head/personnel-201-file
     * The signed-in Head's own employee record, with every current document and
     * its version history ("versions", oldest first).
     */
    public function show(Request $request): JsonResponse
    {
        try {
            $employee = $this->ownEmployee($request, true);

            if (! $employee) {
                return $this->ownNotSetUp();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your 201 file was retrieved successfully.',
                'data'    => [
                    'employee' => $employee,
                    'files'    => $this->ownFilesWithVersions($employee),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->ownServerError($e);
        }
    }
}