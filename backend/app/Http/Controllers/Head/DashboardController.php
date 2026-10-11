<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\LeaveCredit;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\ScheduleBatch;
use App\Models\UnitSection;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * GET /head/dashboard  ->  the "Account Summary" shown on the Head dashboard.
 *
 * Everything here belongs to the signed-in Head (Role-Permission Matrix: Dashboard, Account Summary):
 *  - their own attendance today, leave credits, leave and overtime requests
 *  - their own schedule requests (Draft, Submitted, Approved, Rejected)
 *  - how many requests of the department / unit they head are waiting for an endorsement
 *    (never their own requests)
 *  - the latest announcements
 *
 * Today's shift is not returned here: the page reads it from GET /head/my-schedule,
 * which already applies the "only Approved schedules are official" rule.
 */
class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user?->isHead()) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            $today = now()->toDateString();

            $employee = EmployeeInformation::query()
                ->where('user_id', $user->id)
                ->with([
                    'department:id,department_name',
                    'unit_section:id,unit_section_name',
                    'position:id,position_title',
                ])
                ->first();

            // Schedule requests do not need Employment Details (they are tied to the user)
            $schedules = collect(ScheduleBatch::STATUSES)->mapWithKeys(fn ($status) => [$status => 0]);

            ScheduleBatch::query()
                ->where('created_by', $user->id)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->each(fn ($total, $status) => $schedules->put($status, (int) $total));

            $announcements = Announcement::query()
                ->with('employee_information.user:id,first_name,middle_name,last_name,suffix')
                ->latest('id')
                ->limit(3)
                ->get()
                ->map(fn (Announcement $announcement) => [
                    'id'        => $announcement->id,
                    'title'     => $announcement->announcement_title,
                    'posted_by' => $announcement->employee_information?->user?->full_name,
                    'posted_at' => $announcement->created_at?->toIso8601String(),
                ]);

            // No Employment Details yet: nothing to count for the employee side
            if (! $employee) {
                return $this->respond([
                    'date'          => $today,
                    'has_profile'   => false,
                    'employee'      => null,
                    'scope'         => ['departments' => [], 'units' => []],
                    'attendance'    => null,
                    'leave'         => ['pending' => 0, 'cancellation_requests' => 0, 'credits' => []],
                    'overtime'      => ['pending' => 0],
                    'endorsements'  => ['leave' => 0, 'overtime' => 0],
                    'schedules'     => $schedules,
                    'announcements' => $announcements,
                ]);
            }

            // What this Head heads
            $departments = Department::query()
                ->where('head_employee_id', $employee->id)
                ->get(['id', 'department_name']);

            $units = UnitSection::query()
                ->where('head_employee_id', $employee->id)
                ->get(['id', 'unit_section_name']);

            // Requests of employees in the department(s) / unit(s) this Head heads, never their own
            $inScope = fn (Builder $query) => $query->whereHas('employee_information', function ($e) use ($user, $departments, $units) {
                $e->where('user_id', '!=', $user->id)
                    ->where(function ($scope) use ($departments, $units) {
                        $scope->whereIn('department_id', $departments->pluck('id'))
                            ->orWhereIn('unit_section_id', $units->pluck('id'));
                    });
            });

            $attendance = Attendance::query()
                ->where('employee_id', $employee->id)
                ->where('date', $today)
                ->orderBy('id')
                ->first();

            $credits = LeaveCredit::query()
                ->where('employee_id', $employee->id)
                ->whereIn('leave_type', ['vacation', 'sick', 'special'])
                ->get(['leave_type', 'used', 'remaining'])
                ->sortBy(fn (LeaveCredit $credit) => array_search($credit->leave_type, ['vacation', 'sick', 'special'], true))
                ->values()
                ->map(fn (LeaveCredit $credit) => [
                    'leave_type' => $credit->leave_type,
                    'used'       => (float) $credit->used,
                    'remaining'  => (float) $credit->remaining,
                ]);

            return $this->respond([
                'date'        => $today,
                'has_profile' => true,
                'employee'    => [
                    'employment_id' => $employee->employment_id,
                    'department'    => $employee->department?->department_name,
                    'unit_section'  => $employee->unit_section?->unit_section_name,
                    'position'      => $employee->position?->position_title,
                ],
                'scope' => [
                    'departments' => $departments->pluck('department_name')->values(),
                    'units'       => $units->pluck('unit_section_name')->values(),
                ],
                'attendance' => $attendance ? [
                    'time_in'           => $this->clock($attendance->time_in),
                    'time_out'          => $this->clock($attendance->time_out),
                    'status'            => $attendance->attendance_status,
                    'late_minutes'      => (int) $attendance->late_minutes,
                    'undertime_minutes' => (int) $attendance->undertime_minutes,
                ] : null,
                'leave' => [
                    'pending' => LeaveDetail::query()
                        ->where('employee_id', $employee->id)
                        ->where('leave_status', LeaveDetail::STATUS_PENDING)
                        ->count(),
                    'cancellation_requests' => LeaveDetail::query()
                        ->where('employee_id', $employee->id)
                        ->where('leave_status', LeaveDetail::STATUS_CANCELLATION_REQUESTED)
                        ->count(),
                    'credits' => $credits,
                ],
                'overtime' => [
                    'pending' => OvertimeDetail::query()
                        ->where('employee_id', $employee->id)
                        ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
                        ->count(),
                ],
                'endorsements' => [
                    // Pending and not endorsed yet (same rule as the Endorse pages)
                    'leave' => LeaveDetail::query()
                        ->where($inScope)
                        ->where('leave_status', LeaveDetail::STATUS_PENDING)
                        ->whereNull('endorsed_by')
                        ->count(),
                    'overtime' => OvertimeDetail::query()
                        ->where($inScope)
                        ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
                        ->whereNull('endorsed_by')
                        ->count(),
                ],
                'schedules'     => $schedules,
                'announcements' => $announcements,
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status'  => 0,
                'message' => 'server error',
            ], 500);
        }
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json([
            'status'  => 1,
            'message' => 'Dashboard summary retrieved successfully.',
            'data'    => $data,
        ]);
    }

    // "20:44:00" -> "8:44 PM"
    private function clock(?string $time): ?string
    {
        return $time ? Carbon::parse($time)->format('g:i A') : null;
    }
}