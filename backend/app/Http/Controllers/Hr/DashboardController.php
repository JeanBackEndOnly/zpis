<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\Position;
use App\Models\ScheduleBatch;
use App\Models\UnitSection;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * GET /hr/dashboard  ->  the "Systems Summary for HR" shown on the HR dashboard.
 *
 * HR-focused version of the admin summary:
 *  - accounts: only the roles HR manages (Employee, Head, Payroll)
 *  - leave / overtime / schedules: only what HR can actually review
 *    (never the HR user's own requests)
 *  - recent activity: admin activity is hidden
 */
class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        try {
            if (! $request->user()?->isHr()) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            $me = $request->user()->id;
            $today = now()->toDateString();

            // Requests filed by someone other than the signed-in HR user
            $notMine = fn ($q) => $q->whereHas(
                'employee_information',
                fn ($e) => $e->where('user_id', '!=', $me)
            );

            // Accounts HR manages (archived accounts are not counted)
            $byRole = User::query()
                ->whereIn('user_role', User::HR_MANAGEABLE_ROLES)
                ->selectRaw('user_role, COUNT(*) as total')
                ->groupBy('user_role')
                ->pluck('total', 'user_role');

            $roles = collect(User::HR_MANAGEABLE_ROLES)
                ->mapWithKeys(fn ($role) => [$role => (int) ($byRole[$role] ?? 0)]);

            // Today's attendance
            $activeEmployees = EmployeeInformation::query()
                ->whereHas('user', fn ($q) => $q->where('status', User::STATUS_ACTIVE))
                ->count();

            $timedIn = Attendance::query()->where('date', $today)->distinct()->count('employee_id');

            $byStatus = Attendance::query()
                ->where('date', $today)
                ->selectRaw('attendance_status, COUNT(*) as total')
                ->groupBy('attendance_status')
                ->pluck('total', 'attendance_status');

            $statuses = collect(Attendance::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]);

            // HR never sees admin activity
            $recent = AuditLog::query()
                ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')])
                ->where(fn ($w) => $w->whereNull('user_role')
                    ->orWhere('user_role', '!=', User::ROLE_ADMIN))
                ->latest('id')
                ->limit(6)
                ->get()
                ->map(fn (AuditLog $log) => [
                    'id'         => $log->id,
                    'module'     => $log->module,
                    'action'     => $log->action,
                    'actor_name' => $log->user?->full_name ?? 'Unknown user',
                    'created_at' => $log->created_at?->toIso8601String(),
                ]);

            return response()->json([
                'status'  => 1,
                'message' => 'Dashboard summary retrieved successfully.',
                'data'    => [
                    'accounts' => [
                        'total'   => (int) $roles->sum(),
                        'active'  => User::query()
                            ->whereIn('user_role', User::HR_MANAGEABLE_ROLES)
                            ->where('status', User::STATUS_ACTIVE)
                            ->count(),
                        'by_role' => $roles,
                    ],
                    'leave' => [
                        'pending' => LeaveDetail::query()
                            ->where('leave_status', LeaveDetail::STATUS_PENDING)
                            ->where($notMine)
                            ->count(),
                        'cancellation_requests' => LeaveDetail::query()
                            ->where('leave_status', LeaveDetail::STATUS_CANCELLATION_REQUESTED)
                            ->where($notMine)
                            ->count(),
                    ],
                    'overtime' => [
                        'pending' => OvertimeDetail::query()
                            ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
                            ->where($notMine)
                            ->count(),
                    ],
                    'attendance' => [
                        'date'             => $today,
                        'active_employees' => $activeEmployees,
                        'timed_in'         => $timedIn,
                        'not_timed_in'     => max(0, $activeEmployees - $timedIn),
                        'by_status'        => $statuses,
                    ],
                    'schedules' => [
                        // Head schedule requests HR can approve / reject (not ones HR created)
                        'awaiting_review' => ScheduleBatch::query()
                            ->where('status', ScheduleBatch::STATUS_SUBMITTED)
                            ->where('created_by', '!=', $me)
                            ->count(),
                    ],
                    'organization' => [
                        'departments'   => Department::query()->count(),
                        'unit_sections' => UnitSection::query()->count(),
                        'positions'     => Position::query()->count(),
                    ],
                    'recent_activity' => $recent,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status'  => 0,
                'message' => 'server error',
            ], 500);
        }
    }
}