<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\UpdateEmploymentRequest;
use App\Http\Requests\Hr\UpdateLeaveRequest;
use App\Http\Requests\Hr\UpdatePersonalRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\LeaveCredit;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use App\Support\SensitiveData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * HR: employee profile (personal info, employment details + salary, leave credits).
 * HR can view, update (audit logged) and archive the profile of every role: Admin, HR,
 * Payroll, Head and Employee (UserPolicy::viewProfile / updateProfile). The employment
 * information of Admin and HR staff must be kept in the HRIS too. Account management
 * (Hr\UsersController) is still limited to Employee, Head and Payroll.
 */
class EmployeeProfileController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every change made on this page
    private const AUDIT_MODULE = 'employee_profile';

    /**
     * List for the Employee Profiles page: every role, including Admin and HR.
     * GET /hr/employees?search=&user_role=&status=&page=
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('viewAny', User::class);

            $users = User::query()
                ->when($request->filled('user_role'), fn ($q) => $q->where('user_role', $request->user_role))
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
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
                'message' => 'Employee profiles retrieved successfully.',
                'data' => $users,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Load the whole profile page in one request:
     * personal info + employment details (with salary) + leave credits.
     */
    public function show(User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('viewProfile', $user);

            return $this->profileResponse($user, 'Employee profile retrieved successfully.');
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Tab 1: Personal Information (saved to the users table).
     */
    public function updatePersonal(UpdatePersonalRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            DB::transaction(function () use ($request, $user) {
                $user->fill($request->validated());

                $new = $user->getDirty();
                $old = Arr::only($user->getOriginal(), array_keys($new));

                $user->save();

                $this->audit($request, 'updated', $user, $old, $new);
            });

            return $this->profileResponse(
                $user->fresh(),
                $user->full_name . "'s personal information has been updated successfully."
            );
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Tab 2: Employment Details (employee_information + salary in employment_details).
     * Creates the employee record the first time it is saved.
     */
    public function updateEmployment(UpdateEmploymentRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            if ($this->hasArchivedEmployeeRecord($user)) {
                return $this->archivedRecord();
            }

            $data = $request->validated();
            $salary = Arr::only($data, ['basic_salary', 'salary_type', 'date_effective']);
            $info = Arr::except($data, array_keys($salary));

            $employee = $user->employee_information; // null until first save

            // A head cannot be moved out of the department they head
            if ($employee && ($conflict = $this->headAssignmentConflict($employee, (int) $info['department_id']))) {
                return response()->json(['status' => 0, 'message' => $conflict], 422);
            }

            DB::transaction(function () use ($request, $user, $employee, $info, $salary) {
                $isNew = $employee === null;
                $employee ??= new EmployeeInformation(['user_id' => $user->id]);
                $employee->fill($info);

                $new = $employee->getDirty();
                $old = $isNew ? [] : Arr::only($employee->getOriginal(), array_keys($new));

                $employee->save();

                [$salaryOld, $salaryNew] = $this->syncSalary($employee, $salary);

                $this->audit(
                    $request,
                    $isNew ? 'created' : 'updated',
                    $employee,
                    $old + $salaryOld,
                    $new + $salaryNew
                );
            });

            return $this->profileResponse(
                $user->fresh(),
                $user->full_name . "'s employment details have been updated successfully."
            );
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Tab 3: Leave Details (leave_credits, one row per leave type).
     */
    public function updateLeave(UpdateLeaveRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            if ($this->hasArchivedEmployeeRecord($user)) {
                return $this->archivedRecord();
            }

            $employee = $user->employee_information;

            if (! $employee) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Save the employment details first before setting leave credits.',
                ], 422);
            }

            DB::transaction(function () use ($request, $employee) {
                $existing = $employee->leaveCredits()->get()->keyBy('leave_type');
                $old = [];
                $new = [];

                foreach ($request->validated()['credits'] as $credit) {
                    $type = $credit['leave_type'];

                    // Only log the values that really changed (a missing row counts as 0)
                    foreach (['used', 'remaining'] as $field) {
                        $before = round((float) ($existing->get($type)?->{$field} ?? 0), 2);
                        $after = round((float) $credit[$field], 2);

                        if ($before !== $after) {
                            $old["{$type}_{$field}"] = $this->money($before);
                            $new["{$type}_{$field}"] = $this->money($after);
                        }
                    }

                    LeaveCredit::updateOrCreate(
                        ['employee_id' => $employee->id, 'leave_type' => $type],
                        ['used' => $credit['used'], 'remaining' => $credit['remaining']]
                    );
                }

                $this->audit($request, 'updated', $employee, $old, $new);
            });

            return $this->profileResponse(
                $user->fresh(),
                $user->full_name . "'s leave credits have been updated successfully."
            );
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Archive the employee record (soft delete). The history and audit log are kept.
     * The account itself stays; archiving accounts is not an HR permission.
     */
    public function archive(Request $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            $employee = $user->employee_information;

            if (! $employee) {
                return response()->json([
                    'status' => 0,
                    'message' => 'This employee has no employment details to archive.',
                ], 422);
            }

            // A head cannot be archived while still assigned to head a department or unit
            $heads = Department::where('head_employee_id', $employee->id)->pluck('department_name')
                ->merge(UnitSection::where('head_employee_id', $employee->id)->pluck('unit_section_name'));

            if ($heads->isNotEmpty()) {
                return response()->json([
                    'status' => 0,
                    'message' => 'This employee is currently the head of ' . $heads->implode(', ')
                        . '. Assign another head in System Management before archiving.',
                ], 422);
            }

            DB::transaction(function () use ($request, $employee) {
                $employee->delete(); // soft delete

                $this->audit(
                    $request,
                    'archived',
                    $employee,
                    ['employee_record' => 'Active'],
                    ['employee_record' => 'Archived']
                );
            });

            return response()->json([
                'status' => 1,
                'message' => $user->full_name . "'s employee record has been archived successfully.",
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Audit log tab: every change made to this employee's profile
     * (personal info, employment details + salary, leave credits), newest first.
     * HR does not see entries made by admin (matrix rule).
     */
    public function auditLogs(Request $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('viewProfile', $user);

            $employeeId = EmployeeInformation::withTrashed()->where('user_id', $user->id)->value('id');

            $logs = AuditLog::query()
                // withTrashed: the actor's name still shows if their account was archived later
                ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')])
                ->where('module', self::AUDIT_MODULE)
                ->where(function ($query) use ($user, $employeeId) {
                    $query->where(fn ($w) => $w->where('auditable_type', User::class)
                        ->where('auditable_id', $user->id));

                    if ($employeeId) {
                        $query->orWhere(fn ($w) => $w->where('auditable_type', EmployeeInformation::class)
                            ->where('auditable_id', $employeeId));
                    }
                })
                // HR never sees admin activity
                ->where(fn ($w) => $w->whereNull('user_role')
                    ->orWhere('user_role', '!=', User::ROLE_ADMIN))
                ->latest('id')
                ->paginate($request->integer('per_page', 10));

            $names = $this->lookupNames($logs->getCollection());

            $logs->getCollection()->transform(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'section' => $this->auditSection($log),
                'actor_name' => $log->user ? $this->fullName($log->user) : 'Unknown user',
                'actor_role' => $log->user_role,
                'is_override' => $log->is_override,
                'reason' => $log->reason,
                'old_values' => $this->resolveNames($log->old_values ?? [], $names),
                'new_values' => $this->resolveNames($log->new_values ?? [], $names),
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

            return response()->json([
                'status' => 1,
                'message' => 'Audit log retrieved successfully.',
                'data' => $logs,
            ], 200);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** Which profile tab an audit row belongs to. */
    private function auditSection(AuditLog $log): string
    {
        if ($log->auditable_type === User::class) {
            return 'Personal Information';
        }

        $keys = array_keys($log->new_values ?? []);
        $isLeave = $keys !== [] && collect($keys)->every(fn ($k) => preg_match('/_(used|remaining)$/', $k));

        return $isLeave ? 'Leave Details' : 'Employment Details';
    }

    /**
     * Logs store ids (department_id, ...). Look the names up once per page so the
     * tab can show "Nursing" instead of "3". Archived records are included.
     */
    private function lookupNames($logs): array
    {
        $ids = ['department_id' => [], 'unit_section_id' => [], 'position_id' => []];

        foreach ($logs as $log) {
            foreach ([$log->old_values ?? [], $log->new_values ?? []] as $values) {
                foreach (array_keys($ids) as $key) {
                    if (! empty($values[$key])) {
                        $ids[$key][] = $values[$key];
                    }
                }
            }
        }

        return [
            'department_id' => Department::withTrashed()
                ->whereIn('id', array_unique($ids['department_id']))->pluck('department_name', 'id')->all(),
            'unit_section_id' => UnitSection::withTrashed()
                ->whereIn('id', array_unique($ids['unit_section_id']))->pluck('unit_section_name', 'id')->all(),
            'position_id' => Position::withTrashed()
                ->whereIn('id', array_unique($ids['position_id']))->pluck('position_title', 'id')->all(),
        ];
    }

    private function resolveNames(array $values, array $names): array
    {
        foreach ($names as $key => $map) {
            if (isset($values[$key])) {
                $values[$key] = $map[$values[$key]] ?? $values[$key];
            }
        }

        // user_id is only set when the employee record is first created: not useful to show
        unset($values['user_id']);

        return $values;
    }

    private function fullName(User $user): string
    {
        return implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name, $user->suffix]));
    }

    /**
     * Keep salary history: when the amount or type changes, the old record is
     * marked as not current and a new current record is created.
     *
     * Returns [old values, new values] of what changed, for the audit log.
     */
    private function syncSalary(EmployeeInformation $employee, array $salary): array
    {
        $current = $employee->employmentDetails()->where('is_current', true)->first();
        $newAmount = $this->money($salary['basic_salary']);

        $changed = ! $current
            || (float) $current->basic_salary !== (float) $salary['basic_salary']
            || $current->salary_type !== $salary['salary_type'];

        if ($changed) {
            $employee->employmentDetails()->where('is_current', true)->update(['is_current' => false]);
            $employee->employmentDetails()->create($salary + ['is_current' => true]);

            return [
                $current ? [
                    'basic_salary' => $this->money($current->basic_salary),
                    'salary_type' => $current->salary_type,
                    'date_effective' => $current->date_effective->format('Y-m-d'),
                ] : [],
                [
                    'basic_salary' => $newAmount,
                    'salary_type' => $salary['salary_type'],
                    'date_effective' => $salary['date_effective'],
                ],
            ];
        }

        if ($current->date_effective->format('Y-m-d') !== $salary['date_effective']) {
            $before = $current->date_effective->format('Y-m-d');
            $current->update(['date_effective' => $salary['date_effective']]);

            return [['date_effective' => $before], ['date_effective' => $salary['date_effective']]];
        }

        return [[], []];
    }

    /**
     * Head is an assignment (departments / unit_section.head_employee_id), and a head must
     * work in the department they head. So an employee who is a head cannot be moved to
     * another department until a new head is assigned in System Management.
     * Returns an error message, or null when the move is allowed.
     */
    private function headAssignmentConflict(EmployeeInformation $employee, int $newDepartmentId): ?string
    {
        if ($newDepartmentId === (int) $employee->department_id) {
            return null;
        }

        $heads = Department::where('head_employee_id', $employee->id)->pluck('department_name')
            ->merge(UnitSection::where('head_employee_id', $employee->id)->pluck('unit_section_name'));

        if ($heads->isEmpty()) {
            return null;
        }

        return 'This employee is currently the head of ' . $heads->implode(', ')
            . '. Assign another head in System Management before moving them to a different department.';
    }

    /**
     * Write one audit_logs row. Nothing is logged when no value changed.
     * Only admin edits are flagged as overrides.
     */
    private function audit(Request $request, string $action, Model $auditable, array $old, array $new): void
    {
        if ($new === []) {
            return;
        }

        $actor = $request->user();

        AuditLog::create([
            'user_id' => $actor->id,
            'user_role' => $actor->user_role,
            'action' => $action,
            'module' => self::AUDIT_MODULE,
            'auditable_type' => $auditable::class,
            'auditable_id' => $auditable->getKey(),
            // X3: government ID numbers show as "[hidden]" in the log (the change itself is still recorded)
            'old_values' => SensitiveData::redact($old) ?: null,
            'new_values' => SensitiveData::redact($new),
            'is_override' => $actor->isAdmin(),
            'ip_address' => $request->ip(),
        ]);
    }

    /**
     * Archived employee records stay in the database and keep their history,
     * so they cannot be edited (or silently re-created) from this page.
     */
    private function hasArchivedEmployeeRecord(User $user): bool
    {
        return EmployeeInformation::onlyTrashed()->where('user_id', $user->id)->exists();
    }

    private function archivedRecord(): JsonResponse
    {
        return response()->json([
            'status' => 0,
            'message' => 'This employee record is archived and cannot be edited.',
        ], 422);
    }

    private function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * Build the full profile payload used by every response.
     */
    private function profile(User $user): array
    {
        // withTrashed: a record keeps showing its department/unit/position even if that was archived later
        $employee = $user->employee_information()
            ->with([
                'department' => fn ($q) => $q->withTrashed(),
                'unit_section' => fn ($q) => $q->withTrashed(),
                'position' => fn ($q) => $q->withTrashed(),
                'currentEmploymentDetail',
            ])
            ->first();

        $credits = $employee
            ? $employee->leaveCredits()->get()->keyBy('leave_type')
            : collect();

        // Always return all four leave types, with zeros when not set yet
        $leaveCredits = collect(LeaveCredit::TYPES)->map(function ($type) use ($credits) {
            $credit = $credits->get($type);

            return [
                'leave_type' => $type,
                'used' => $credit?->used ?? '0.00',
                'remaining' => $credit?->remaining ?? '0.00',
            ];
        })->values();

        return [
            'user' => $user,
            // null until employment details are saved. Admin and HR edit the government ID numbers here, so
            // they are made visible on purpose (the model hides them everywhere else).
            'employment' => $employee?->makeVisible(SensitiveData::GOVERNMENT_ID_COLUMNS),
            'leave_credits' => $leaveCredits,
            'head_of' => $this->headAssignments($employee),
        ];
    }

    /**
     * The departments / units this employee is assigned to head (read-only here;
     * assignments are managed in System Management).
     */
    private function headAssignments(?EmployeeInformation $employee): array
    {
        if (! $employee) {
            return [];
        }

        return Department::where('head_employee_id', $employee->id)->get(['id', 'department_name'])
            ->map(fn ($d) => ['type' => 'department', 'id' => $d->id, 'name' => $d->department_name])
            ->concat(
                UnitSection::where('head_employee_id', $employee->id)->get(['id', 'unit_section_name'])
                    ->map(fn ($u) => ['type' => 'unit_section', 'id' => $u->id, 'name' => $u->unit_section_name])
            )
            ->values()
            ->all();
    }

    private function profileResponse(User $user, string $message): JsonResponse
    {
        return response()->json([
            'status' => 1,
            'message' => $message,
            'data' => $this->profile($user),
        ], 200);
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