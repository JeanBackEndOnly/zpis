<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\UsersRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * HR: accounts management.
 * HR can create, edit and view Employee, Head and Payroll accounts only.
 * HR cannot see, create or edit Admin or HR accounts, and cannot archive any account.
 */
class UsersController extends Controller
{
    use AuthorizesRequests;

    /**
     * GET /hr/users?search=&user_role=&status=&page=
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', User::class);

            $users = User::query()
                ->whereIn('user_role', User::HR_MANAGEABLE_ROLES)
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
                'status'  => 1,
                'message' => 'Users retrieved successfully.',
                'data'    => $users,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /hr/users
     * The role must be Employee, Head or Payroll (enforced in Hr\UsersRequest).
     */
    public function store(UsersRequest $request): JsonResponse
    {
        try {
            $this->authorize('create', User::class);

            // The password is hashed automatically by the model's 'hashed' cast
            $user = User::create($request->validated());

            return response()->json([
                'status'  => 1,
                'message' => $user->full_name . ' has been created successfully.',
                'data'    => $user,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /hr/users/{user}
     * UserPolicy::view lets HR open Employee, Head and Payroll accounts only.
     */
    public function show(User $user): JsonResponse
    {
        try {
            $this->authorize('view', $user);

            return response()->json([
                'status'  => 1,
                'message' => 'User retrieved successfully.',
                'data'    => $user,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT/PATCH /hr/users/{user}
     * UserPolicy::update lets HR edit Employee, Head and Payroll accounts only.
     */
    public function update(UsersRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('update', $user);

            $data = $request->validated();

            // Leaving the password blank means "keep the current password"
            if (empty($data['password'])) {
                unset($data['password']);
            }

            $newRole = $data['user_role'] ?? $user->user_role;

            $roleChanged = $newRole !== $user->user_role;

            $user->update($data);

            // Deactivated users and users whose role changed must log in again
            if ($user->status !== User::STATUS_ACTIVE || $roleChanged) {
                $user->tokens()->delete();
            }

            return response()->json([
                'status'  => 1,
                'message' => $user->full_name . ' has been updated successfully.',
                'data'    => $user->fresh(),
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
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