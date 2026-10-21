<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\LeaveDate;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin / HR attendance (read only here):
 *  - GET /admin/attendance            attendance logs
 *  - GET /admin/attendance/dtr        Daily Time Record of one employee for a date range
 *  - GET /admin/attendance/employees  employee picker for the DTR
 * Editing attendance (remark required, logged) belongs to HR and is not part of this controller.
 */
class AttendanceController extends Controller
{
    use AuthorizesRequests;

    private const MAX_DTR_DAYS = 62;

    private const RELATIONS = [
        'employee_information:id,user_id,department_id,unit_section_id,employment_id',
        'employee_information.user:id,first_name,middle_name,last_name,suffix',
        'employee_information.department:id,department_name',
        'employee_information.unit_section:id,unit_section_name',
    ];

    /**
     * GET /admin/attendance
     *     ?search=&department_id=&unit_section_id=&attendance_status=&date_from=&date_to=&page=
     * Newest first. "summary" counts the rows of the current filters (ignoring the status filter).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Attendance::class);

            $validator = Validator::make($request->all(), [
                'attendance_status' => ['nullable', Rule::in(Attendance::STATUSES)],
                'date_from'         => ['nullable', 'date_format:Y-m-d', 'required_with:date_to'],
                'date_to'           => ['nullable', 'date_format:Y-m-d', 'required_with:date_from', 'after_or_equal:date_from'],
            ], [
                'date_to.after_or_equal'  => 'The end date must be on or after the start date.',
                'date_from.required_with' => 'Please provide both a start date and an end date.',
                'date_to.required_with'   => 'Please provide both a start date and an end date.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator->errors()->first(), $validator->errors());
            }

            $base = $this->filtered($request);

            $summary = (clone $base)
                ->select('attendance_status', DB::raw('count(*) as total'))
                ->groupBy('attendance_status')
                ->pluck('total', 'attendance_status');

            $logs = (clone $base)
                ->with(self::RELATIONS)
                ->when($request->filled('attendance_status'), fn ($q) => $q->where('attendance_status', $request->attendance_status))
                ->orderByDesc('date')
                ->orderByDesc('time_in')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 15));

            return response()->json([
                'status'  => 1,
                'message' => 'Attendance logs retrieved successfully.',
                'data'    => $logs,
                'summary' => collect(Attendance::STATUSES)
                    ->mapWithKeys(fn ($status) => [$status => (int) ($summary[$status] ?? 0)])
                    ->all(),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/attendance/dtr?employee_id=&date_from=&date_to=
     * One row per calendar day in the range (days without a log are shown too), plus totals.
     */
    public function dtr(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Attendance::class);

            $validator = Validator::make($request->all(), [
                'employee_id' => ['required', 'integer', Rule::exists('employee_information', 'id')],
                'date_from'   => ['required', 'date_format:Y-m-d'],
                'date_to'     => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            ], [
                'employee_id.required'   => 'Please choose an employee.',
                'date_from.required'     => 'Please choose a start date.',
                'date_to.required'       => 'Please choose an end date.',
                'date_to.after_or_equal' => 'The end date must be on or after the start date.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator->errors()->first(), $validator->errors());
            }

            $from = Carbon::createFromFormat('Y-m-d', $request->date_from)->startOfDay();
            $to = Carbon::createFromFormat('Y-m-d', $request->date_to)->startOfDay();

            if ($from->diffInDays($to) + 1 > self::MAX_DTR_DAYS) {
                return $this->invalid('Please choose a date range of at most ' . self::MAX_DTR_DAYS . ' days.');
            }

            $employee = EmployeeInformation::query()
                ->with([
                    'user:id,first_name,middle_name,last_name,suffix',
                    'department:id,department_name',
                    'unit_section:id,unit_section_name',
                    'position:id,position_title',
                ])
                ->findOrFail($request->employee_id);

            $logs = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('date')
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Attendance $row) => substr((string) $row->date, 0, 10));

            // Days covered by an approved leave (so a missing log is not mistaken for an absence)
            $leaveDays = LeaveDate::query()
                ->whereBetween('leave_date', [$from->toDateString(), $to->toDateString()])
                ->whereHas('leave_detail', function ($q) use ($employee) {
                    $q->where('employee_id', $employee->id)
                        ->where('leave_status', LeaveDetail::STATUS_APPROVED);
                })
                ->get()
                ->map(fn ($d) => $d->leave_date->format('Y-m-d'))
                ->flip();

            // Approved overtime requests of the employee, in minutes per day.
            // Only requests with the status "approved" count (pending, disapproved and cancelled ones do not).
            $overtimeMinutes = OvertimeDetail::query()
                ->without('endorser')
                ->select(['overtime_date', 'total_hours'])
                ->where('employee_id', $employee->id)
                ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
                ->whereBetween('overtime_date', [$from->toDateString(), $to->toDateString()])
                ->get()
                ->groupBy(fn (OvertimeDetail $overtime) => $overtime->overtime_date->format('Y-m-d'))
                ->map(fn ($group) => (int) round($group->sum('total_hours') * 60));

            $rows = [];
            $totals = [
                'days_present'      => 0,
                'late_count'        => 0,
                'late_minutes'      => 0,
                'undertime_count'   => 0,
                'undertime_minutes' => 0,
                'leave_days'        => 0,
                'worked_minutes'    => 0,
                'overtime_minutes'  => 0,
            ];

            foreach (CarbonPeriod::create($from, $to) as $day) {
                $date = $day->toDateString();
                $log = $logs->get($date)?->first();

                $worked = null;
                if ($log && $log->time_in && $log->time_out) {
                    $in = Carbon::parse($date . ' ' . $log->time_in);
                    $out = Carbon::parse($date . ' ' . $log->time_out);
                    $worked = $out->greaterThan($in) ? (int) $in->diffInMinutes($out) : 0;
                }

                if ($log) {
                    $totals['days_present']++;
                    $totals['late_minutes'] += (int) $log->late_minutes;
                    $totals['undertime_minutes'] += (int) $log->undertime_minutes;
                    $totals['worked_minutes'] += $worked ?? 0;
                    if ((int) $log->late_minutes > 0 || $log->attendance_status === 'late') {
                        $totals['late_count']++;
                    }
                    if ((int) $log->undertime_minutes > 0 || $log->attendance_status === 'undertime') {
                        $totals['undertime_count']++;
                    }
                } elseif ($leaveDays->has($date)) {
                    $totals['leave_days']++;
                }

                $overtime = (int) ($overtimeMinutes->get($date) ?? 0);
                $totals['overtime_minutes'] += $overtime;

                $rows[] = [
                    'date'              => $date,
                    'day'               => $day->format('D'),
                    'time_in'           => $log?->time_in,
                    'time_out'          => $log?->time_out,
                    'time_in_method'    => $log?->time_in_method,
                    'time_out_method'   => $log?->time_out_method,
                    'status'            => $log?->attendance_status ?? ($leaveDays->has($date) ? 'leave' : null),
                    'late_minutes'      => (int) ($log?->late_minutes ?? 0),
                    'undertime_minutes' => (int) ($log?->undertime_minutes ?? 0),
                    'worked_minutes'    => $worked,
                    'overtime_minutes'  => $overtime,
                    'is_edited'         => (bool) ($log?->is_edited ?? false),
                    'edit_remark'       => $log?->edit_remark,
                ];
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Daily time record retrieved successfully.',
                'data'    => [
                    'employee' => $employee,
                    'date_from' => $from->toDateString(),
                    'date_to'   => $to->toDateString(),
                    'rows'      => $rows,
                    'totals'    => $totals,
                ],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/attendance/employees?search=
     * Small list for the DTR employee picker (archived employees are left out).
     */
    public function employees(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Attendance::class);

            $employees = EmployeeInformation::query()
                ->with('user:id,first_name,middle_name,last_name,suffix')
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('employment_id', 'like', $search)
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->where('first_name', 'like', $search)
                                    ->orWhere('middle_name', 'like', $search)
                                    ->orWhere('last_name', 'like', $search);
                            });
                    });
                })
                ->orderBy('employment_id')
                ->limit(20)
                ->get(['id', 'user_id', 'employment_id']);

            return response()->json([
                'status'  => 1,
                'message' => 'Employees retrieved successfully.',
                'data'    => $employees,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * The filters shared by the list and its summary (everything except the status).
     */
    private function filtered(Request $request)
    {
        return Attendance::query()
            ->when($request->filled('department_id'), function ($query) use ($request) {
                $query->whereHas('employee_information', fn ($e) => $e->where('department_id', $request->department_id));
            })
            ->when($request->filled('unit_section_id'), function ($query) use ($request) {
                $query->whereHas('employee_information', fn ($e) => $e->where('unit_section_id', $request->unit_section_id));
            })
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%' . $request->search . '%';
                $query->whereHas('employee_information', function ($e) use ($search) {
                    $e->where('employment_id', 'like', $search)
                        ->orWhereHas('user', function ($u) use ($search) {
                            $u->where('first_name', 'like', $search)
                                ->orWhere('middle_name', 'like', $search)
                                ->orWhere('last_name', 'like', $search);
                        });
                });
            })
            ->when($request->filled('date_from') && $request->filled('date_to'), function ($query) use ($request) {
                $query->whereBetween('date', [$request->date_from, $request->date_to]);
            });
    }

    private function invalid(string $message, $errors = null): JsonResponse
    {
        return response()->json(array_filter([
            'status'  => 0,
            'message' => $message,
            'errors'  => $errors,
        ], fn ($v) => $v !== null), 422);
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