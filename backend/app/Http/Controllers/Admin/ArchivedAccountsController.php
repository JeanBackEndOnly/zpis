<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Archived accounts (admin only, see the "admin" middleware on the route group).
 * Archiving an account keeps its record and history, so the admin can also bring it back.
 * The restore is written to the audit log by AuditObserver.
 */
class ArchivedAccountsController extends Controller
{
    /**
     * GET /admin/archived-users?search=&user_role=&page=
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $users = User::onlyTrashed()
                ->when($request->filled('user_role'), fn ($q) => $q->where('user_role', $request->user_role))
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('first_name', 'like', $search)
                            ->orWhere('middle_name', 'like', $search)
                            ->orWhere('last_name', 'like', $search)
                            ->orWhere('email', 'like', $search);
                    });
                })
                ->orderByDesc('deleted_at')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Archived accounts retrieved successfully.',
                'data'    => $users,
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/archived-users/{user}/restore
     * (the route uses withTrashed(), otherwise archived users are not found)
     */
    public function restore(User $user): JsonResponse
    {
        try {
            if (! $user->trashed()) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'This account is not archived.',
                ], 422);
            }

            $user->restore();

            return response()->json([
                'status'  => 1,
                'message' => $user->full_name . ' has been restored. They can log in again.',
                'data'    => $user->fresh(),
            ]);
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