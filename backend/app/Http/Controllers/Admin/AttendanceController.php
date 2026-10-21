<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\LeaveDate;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\ScheduleBatch;
use App\Services\Attendance\WorkHours;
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
 *  - GET /admin/attendance                    attendance logs
 *  - GET /admin/attendance/dtr                Daily Time Record of one employee for a date range
 *  - GET /admin/attendance/overtime-summary   approved overtime hours of all employees for a period (payroll)
 *  - GET /admin/attendance/employees          employee picker for the DTR
 * Editing attendance (remark required, logged) belongs to HR and is not part of this controller.
 */
class AttendanceController extends Controller
{
    use AuthorizesRequests;

    private const MAX_DTR_DAYS = 62;

    private const MAX_SUMMARY_DAYS = 62;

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
     *
     * A day has up to four punches: time in (AM), time out (AM), time in (PM), time out (PM).
     *
     * Hours of a day:
     *  - regular_minutes  = time inside the scheduled shift. With both lunch punches the real lunch is left out;
     *                       without them the standard break (config/attendance.php) is deducted.
     *  - overtime_minutes = approved overtime requests of that day
     *  - total_minutes    = regular + overtime
     *  - beyond_shift_minutes = time logged outside the shift (information only, not paid without an approved request)
     *  - worked_minutes   = same as regular_minutes (kept so older screens keep working)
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

            // The official shift of each day (same rule as the attendance alerts): a row assigned directly,
            // or a row of an approved schedule request. It applies to its schedule_date, else its effective_date.
            // Ordered by id, so when a day has two rows the newest one wins.
            $shifts = EmployeeSchedule::query()
                ->with('schedule_template:id,schedule_from,schedule_to')
                ->where('employee_schedule.employee_id', $employee->id)
                ->where(function ($q) {
                    $q->whereNull('employee_schedule.schedule_batch_id')
                        ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
                })
                ->whereRaw(
                    'COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?',
                    [$from->toDateString(), $to->toDateString()]
                )
                ->orderBy('employee_schedule.id')
                ->get()
                ->keyBy(fn (EmployeeSchedule $row) => ($row->schedule_date ?? $row->effective_date)->format('Y-m-d'));

            $breakMinutes = (int) config('attendance.break_minutes', 60);
            $breakAfter = (int) config('attendance.break_deduct_after_minutes', 300);

            $rows = [];
            $totals = [
                'days_present'         => 0,
                'late_count'           => 0,
                'late_minutes'         => 0,
                'undertime_count'      => 0,
                'undertime_minutes'    => 0,
                'leave_days'           => 0,
                'worked_minutes'       => 0, // same as regular_minutes
                'regular_minutes'      => 0,
                'break_minutes'        => 0,
                'beyond_shift_minutes' => 0,
                'overtime_minutes'     => 0,
                'total_minutes'        => 0, // regular + approved overtime
            ];

            foreach (CarbonPeriod::create($from, $to) as $day) {
                $date = $day->toDateString();
                $log = $logs->get($date)?->first();

                $hours = null;
                if ($log && $log->time_in && $log->time_out) {
                    $template = $shifts->get($date)?->schedule_template;

                    $hours = WorkHours::calculate(
                        $date,
                        $log->time_in,
                        $log->time_out,
                        $template?->schedule_from,
                        $template?->schedule_to,
                        $breakMinutes,
                        $breakAfter,
                        $log->time_out_am,
                        $log->time_in_pm,
                    );
                }

                $regular = $hours['regular_minutes'] ?? null;

                if ($log) {
                    $totals['days_present']++;
                    $totals['late_minutes'] += (int) $log->late_minutes;
                    $totals['undertime_minutes'] += (int) $log->undertime_minutes;
                    $totals['regular_minutes'] += $regular ?? 0;
                    $totals['break_minutes'] += $hours['break_minutes'] ?? 0;
                    $totals['beyond_shift_minutes'] += $hours['beyond_shift_minutes'] ?? 0;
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
                    'date'                 => $date,
                    'day'                  => $day->format('D'),
                    'time_in'              => $log?->time_in,
                    'time_out_am'          => $log?->time_out_am,
                    'time_in_pm'           => $log?->time_in_pm,
                    'time_out'             => $log?->time_out,
                    'time_in_method'       => $log?->time_in_method,
                    'time_out_method'      => $log?->time_out_method,
                    'status'               => $log?->attendance_status ?? ($leaveDays->has($date) ? 'leave' : null),
                    'late_minutes'         => (int) ($log?->late_minutes ?? 0),
                    'undertime_minutes'    => (int) ($log?->undertime_minutes ?? 0),
                    'raw_minutes'          => $hours['raw_minutes'] ?? null,
                    'break_minutes'        => $hours['break_minutes'] ?? null,
                    'regular_minutes'      => $regular,
                    'beyond_shift_minutes' => $hours['beyond_shift_minutes'] ?? null,
                    'worked_minutes'       => $regular,
                    'overtime_minutes'     => $overtime,
                    'is_edited'            => (bool) ($log?->is_edited ?? false),
                    'edit_remark'          => $log?->edit_remark,
                ];
            }

            $totals['worked_minutes'] = $totals['regular_minutes'];
            $totals['total_minutes'] = $totals['regular_minutes'] + $totals['overtime_minutes'];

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
     * GET /admin/attendance/overtime-summary?date_from=&date_to=&department_id=&unit_section_id=&search=
     * Approved overtime of every employee for a period: number of approved requests and total hours.
     * Only approved requests count. This is the list payroll needs.
     */
    public function overtimeSummary(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Attendance::class);

            $validator = Validator::make($request->all(), [
                'date_from'       => ['required', 'date_format:Y-m-d'],
                'date_to'         => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
                'department_id'   => ['nullable', 'integer'],
                'unit_section_id' => ['nullable', 'integer'],
                'search'          => ['nullable', 'string', 'max:100'],
            ], [
                'date_from.required'     => 'Please choose a start date.',
                'date_to.required'       => 'Please choose an end date.',
                'date_to.after_or_equal' => 'The end date must be on or after the start date.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator->errors()->first(), $validator->errors());
            }

            $from = Carbon::createFromFormat('Y-m-d', $request->date_from)->startOfDay();
            $to = Carbon::createFromFormat('Y-m-d', $request->date_to)->startOfDay();

            if ($from->diffInDays($to) + 1 > self::MAX_SUMMARY_DAYS) {
                return $this->invalid('Please choose a date range of at most ' . self::MAX_SUMMARY_DAYS . ' days.');
            }

            $overtime = OvertimeDetail::query()
                ->without('endorser')
                ->with(['employee_information' => function ($q) {
                    $q->withTrashed()
                        ->select(['id', 'user_id', 'department_id', 'unit_section_id', 'employment_id'])
                        ->with([
                            'user:id,first_name,middle_name,last_name,suffix',
                            'department:id,department_name',
                            'unit_section:id,unit_section_name',
                        ]);
                }])
                ->select(['id', 'employee_id', 'overtime_date', 'total_hours'])
                ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
                ->whereBetween('overtime_date', [$from->toDateString(), $to->toDateString()])
                ->when($request->filled('department_id'), function ($query) use ($request) {
                    $query->whereHas('employee_information', fn ($e) => $e->withTrashed()->where('department_id', $request->department_id));
                })
                ->when($request->filled('unit_section_id'), function ($query) use ($request) {
                    $query->whereHas('employee_information', fn ($e) => $e->withTrashed()->where('unit_section_id', $request->unit_section_id));
                })
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->whereHas('employee_information', function ($e) use ($search) {
                        $e->withTrashed()->where(function ($w) use ($search) {
                            $w->where('employment_id', 'like', $search)
                                ->orWhereHas('user', function ($u) use ($search) {
                                    $u->where('first_name', 'like', $search)
                                        ->orWhere('middle_name', 'like', $search)
                                        ->orWhere('last_name', 'like', $search);
                                });
                        });
                    });
                })
                ->get();

            $rows = $overtime
                ->groupBy('employee_id')
                ->map(function ($group, $employeeId) {
                    $info = $group->first()->employee_information;
                    $minutes = (int) round($group->sum('total_hours') * 60);

                    return [
                        'employee_id'       => (int) $employeeId,
                        'employment_id'     => $info?->employment_id,
                        'user'              => $info?->user,
                        'department_name'   => $info?->department?->department_name,
                        'unit_section_name' => $info?->unit_section?->unit_section_name,
                        'requests_count'    => $group->count(),
                        'approved_minutes'  => $minutes,
                        'approved_hours'    => round($minutes / 60, 2),
                    ];
                })
                ->sortBy(fn (array $row) => mb_strtolower(
                    ($row['user']?->last_name ?? '') . ' ' . ($row['user']?->first_name ?? '')
                ))
                ->values();

            $totalMinutes = (int) $rows->sum('approved_minutes');

            return response()->json([
                'status'  => 1,
                'message' => 'Overtime summary retrieved successfully.',
                'data'    => [
                    'date_from' => $from->toDateString(),
                    'date_to'   => $to->toDateString(),
                    'rows'      => $rows,
                    'totals'    => [
                        'employees'        => $rows->count(),
                        'requests'         => (int) $rows->sum('requests_count'),
                        'approved_minutes' => $totalMinutes,
                        'approved_hours'   => round($totalMinutes / 60, 2),
                    ],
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