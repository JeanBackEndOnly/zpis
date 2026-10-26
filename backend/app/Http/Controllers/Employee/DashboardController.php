<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\LeaveCredit;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * GET /employee/dashboard  ->  the "Account Summary" shown on the Employee dashboard.
 *
 * Everything here belongs to the signed-in Employee (Role-Permission Matrix: Dashboard, Account Summary):
 *  - their own attendance today
 *  - their own leave credits, leave requests and overtime requests
 *
 * Payroll staff are normal employees too, so the Payroll role reads its own summary from here
 * as well (payroll step F1).
 *
 * Today's shift is not returned here: the page reads it from GET /employee/my-schedule,
 * which already applies the "only Approved schedules are official" rule.
 */
class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user?->hasRole(User::ROLE_EMPLOYEE, User::ROLE_PAYROLL)) {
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

            // No Employment Details yet: nothing to count
            if (! $employee) {
                return $this->respond([
                    'date'        => $today,
                    'has_profile' => false,
                    'employee'    => null,
                    'attendance'  => null,
                    'leave'       => [
                        'pending'               => 0,
                        'approved'              => 0,
                        'cancellation_requests' => 0,
                        'credits'               => [],
                    ],
                    'overtime'    => ['pending' => 0, 'approved' => 0],
                ]);
            }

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

            $leaveCount = fn (string $status) => LeaveDetail::query()
                ->where('employee_id', $employee->id)
                ->where('leave_status', $status)
                ->count();

            $overtimeCount = fn (string $status) => OvertimeDetail::query()
                ->where('employee_id', $employee->id)
                ->where('overtime_status', $status)
                ->count();

            return $this->respond([
                'date'        => $today,
                'has_profile' => true,
                'employee'    => [
                    'employment_id' => $employee->employment_id,
                    'department'    => $employee->department?->department_name,
                    'unit_section'  => $employee->unit_section?->unit_section_name,
                    'position'      => $employee->position?->position_title,
                ],
                'attendance' => $attendance ? [
                    'time_in'           => $this->clock($attendance->time_in),
                    'time_out'          => $this->clock($attendance->time_out),
                    'status'            => $attendance->attendance_status,
                    'late_minutes'      => (int) $attendance->late_minutes,
                    'undertime_minutes' => (int) $attendance->undertime_minutes,
                ] : null,
                'leave' => [
                    'pending'               => $leaveCount(LeaveDetail::STATUS_PENDING),
                    'approved'              => $leaveCount(LeaveDetail::STATUS_APPROVED),
                    'cancellation_requests' => $leaveCount(LeaveDetail::STATUS_CANCELLATION_REQUESTED),
                    'credits'               => $credits,
                ],
                'overtime' => [
                    'pending'  => $overtimeCount(OvertimeDetail::STATUS_PENDING),
                    'approved' => $overtimeCount(OvertimeDetail::STATUS_APPROVED),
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