<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsersRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UsersController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', User::class);

            $users = User::query()
                ->when($request->user()->isHr(), function ($query) {
                    $query->whereIn('user_role', User::HR_MANAGEABLE_ROLES);
                })
                ->when($request->filled('user_role'), function ($query) use ($request) {
                    $query->where('user_role', $request->user_role);
                })
                ->when($request->filled('status'), function ($query) use ($request) {
                    $query->where('status', $request->status);
                })
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('first_name', 'like', $search)
                          ->orWhere('middle_name', 'like', $search)
                          ->orWhere('last_name', 'like', $search)
                          ->orWhere('email', 'like', $search);
                    });
                })
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status' => 1,
                'message' => 'Users retrieved successfully.',
                'data' => $users,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(UsersRequest $request): JsonResponse
    {
        try {
            $this->authorize('create', User::class);

            // The password is hashed automatically by the model's 'hashed' cast
            $user = User::create($request->validated());

            return response()->json([
                'status' => 1,
                'message' => $user->full_name . ' has been created successfully.',
                'data' => $user,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(User $user): JsonResponse
    {
        try {
            $this->authorize('view', $user);

            return response()->json([
                'status' => 1,
                'message' => 'User retrieved successfully.',
                'data' => $user,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UsersRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('update', $user);

            $data = $request->validated();

            // Leaving the password blank means "keep the current password"
            if (empty($data['password'])) {
                unset($data['password']);
            }

            // Keep at least one active admin
            $newRole   = $data['user_role'] ?? $user->user_role;
            $newStatus = $data['status'] ?? $user->status;

            // An admin cannot demote or deactivate their own account
            if ($request->user()->is($user)
                && ($newRole !== User::ROLE_ADMIN || $newStatus !== User::STATUS_ACTIVE)) {
                return response()->json([
                    'status' => 0,
                    'message' => 'You cannot remove your own admin role or deactivate your own account.',
                ], 422);
            }

            if ($user->isAdmin()
                && ($newRole !== User::ROLE_ADMIN || $newStatus !== User::STATUS_ACTIVE)
                && $this->isLastActiveAdmin($user)) {
                return response()->json([
                    'status' => 0,
                    'message' => 'This is the last active admin. Keep at least one active admin account.',
                ], 422);
            }

            $roleChanged = $newRole !== $user->user_role;

            $user->update($data);

            // Deactivated users and users whose role changed must log in again
            if ($user->status !== User::STATUS_ACTIVE || $roleChanged) {
                $user->tokens()->delete();
            }

            return response()->json([
                'status' => 1,
                'message' => $user->full_name . ' has been updated successfully.',
                'data' => $user->fresh(),
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /admin/users/{user}
     * Archives the account (soft delete). The record and its history are kept.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        try {
            $this->authorize('archive', $user);

            if ($user->isAdmin() && $this->isLastActiveAdmin($user)) {
                return response()->json([
                    'status' => 0,
                    'message' => 'You cannot archive the last active admin.',
                ], 422);
            }

            $name = $user->full_name;

            $user->tokens()->delete();
            $user->delete(); // soft delete

            return response()->json([
                'status' => 1,
                'message' => $name . ' has been archived successfully.',
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return ! User::query()
            ->where('user_role', User::ROLE_ADMIN)
            ->where('status', User::STATUS_ACTIVE)
            ->where('id', '!=', $user->id)
            ->exists();
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status' => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status' => 0,
            'message' => 'server error',
        ], 500);
    }
}