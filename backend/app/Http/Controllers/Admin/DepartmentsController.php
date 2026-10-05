<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Models\Department;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DepartmentsController extends Controller
{
    use AuthorizesRequests;

    // Loads the head employee together with the name fields (see Department::getHeadNameAttribute)
    private const HEAD = 'head.user:id,first_name,middle_name,last_name,suffix';

    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Department::class);

            $departments = Department::query()
                ->with(self::HEAD)
                ->when($request->filled('organization'), function ($query) use ($request) {
                    $query->where('organization', $request->organization);
                })
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('department_name', 'like', $search)
                          ->orWhere('department_code', 'like', $search);
                    });
                })
                ->orderBy('department_name')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status' => 1,
                'message' => 'Departments retrieved successfully.',
                'data' => $departments,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(DepartmentRequest $request): JsonResponse
    {
        try {
            $this->authorize('create', Department::class);

            $department = Department::create($request->validated());

            return response()->json([
                'status' => 1,
                'message' => $department->department_name . ' has been created successfully.',
                'data' => $department->load(self::HEAD),
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Department $department): JsonResponse
    {
        try {
            $this->authorize('view', $department);

            return response()->json([
                'status' => 1,
                'message' => 'Department retrieved successfully.',
                'data' => $department->load(self::HEAD),
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(DepartmentRequest $request, Department $department): JsonResponse
    {
        try {
            $this->authorize('update', $department);

            $department->update($request->validated());

            return response()->json([
                'status' => 1,
                'message' => $department->department_name . ' has been updated successfully.',
                'data' => $department->fresh(self::HEAD),
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /admin/departments/{department}
     * Archives the department (soft delete). Blocked while it is still in use.
     */
    public function destroy(Department $department): JsonResponse
    {
        try {
            $this->authorize('delete', $department);

            $inUse = [];
            if ($department->unit_sections()->exists()) {
                $inUse[] = 'unit sections';
            }
            if ($department->positions()->exists()) {
                $inUse[] = 'positions';
            }
            if ($department->employees()->exists()) {
                $inUse[] = 'employees';
            }

            if ($inUse) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Cannot archive ' . $department->department_name
                        . ' because it is still used by ' . implode(', ', $inUse)
                        . '. Archive or reassign them first.',
                ], 409);
            }

            $name = $department->department_name;
            $department->delete(); // soft delete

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