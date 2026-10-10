<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Admin\EmployeeScheduleController as AdminEmployeeScheduleController;
use App\Models\EmployeeSchedule;
use App\Models\ScheduleBatch;
use App\Models\User;
use App\Support\ScheduleScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * HR: employee schedules (Role-Permission Matrix).
 *  - Create / change / remove schedules for employees of the department or unit section
 *    HR is assigned to head (ScheduleScope, the same "head assignment" rule as everyone else).
 *  - View every employee schedule (list, roster board, CSV export).
 *  - My Schedule: HR's own official schedule.
 *
 * index, roster, export, employees, store, show and update are shared with the admin
 * controller: the policy allows HR and EmployeeScheduleRequest applies the head-scope rule to HR.
 * Only destroy (the admin version has no $request) and mine() are written here.
 */
class EmployeeScheduleController extends AdminEmployeeScheduleController
{
    private const MY_RELATIONS = [
        'employee_information.user:id,first_name,middle_name,last_name,suffix',
        'schedule_template',
    ];

    private const MY_MAX_DAYS = 62;

    /**
     * DELETE /hr/employee-schedules/{employee_schedule}
     * Only inside a department / unit section HR heads.
     */
    public function destroy(EmployeeSchedule $employee_schedule): JsonResponse
    {
        try {
            $this->authorize('delete', $employee_schedule);

            $employee = $employee_schedule->employee_information()->first(['id', 'department_id', 'unit_section_id']);

            if ($employee && ! (new ScheduleScope(request()->user()))->covers($employee->department_id, $employee->unit_section_id)) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You can only change schedules of employees in a department or unit you head.',
                ], 403);
            }

            $employee_schedule->load(self::MY_RELATIONS);
            $owner = $this->ownerName($employee_schedule->employee_information?->user);
            $employee_schedule->delete();

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule for ' . $owner . ' has been removed successfully.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->denied();
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    /**
     * GET /hr/my-schedule?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD
     *
     * The logged-in HR user's OWN official schedule, one entry per day (default: the current
     * month, at most 62 days). Only official schedules count: rows assigned directly, or rows
     * that belong to an Approved schedule request.
     *
     *  - A schedule without schedule_date carries forward from its effective date until the
     *    employee's next schedule starts.
     *  - A schedule with schedule_date (per-day shift) applies to that one day only.
     *  - A day without a schedule is OFF (shift = null).
     */
    public function mine(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date_from' => ['nullable', 'date_format:Y-m-d', 'required_with:date_to'],
                'date_to'   => ['nullable', 'date_format:Y-m-d', 'required_with:date_from', 'after_or_equal:date_from'],
            ], [
                'date_from.date_format'   => 'The start date must use the format YYYY-MM-DD.',
                'date_to.date_format'     => 'The end date must use the format YYYY-MM-DD.',
                'date_to.after_or_equal'  => 'The end date must be on or after the start date.',
                'date_from.required_with' => 'Please provide both a start date and an end date.',
                'date_to.required_with'   => 'Please provide both a start date and an end date.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => 0,
                    'message' => $validator->errors()->first(),
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $from = $request->filled('date_from')
                ? Carbon::createFromFormat('Y-m-d', $request->date_from)->startOfDay()
                : Carbon::now()->startOfMonth()->startOfDay();

            $to = $request->filled('date_to')
                ? Carbon::createFromFormat('Y-m-d', $request->date_to)->startOfDay()
                : Carbon::now()->endOfMonth()->startOfDay();

            if ((int) $from->diffInDays($to) + 1 > self::MY_MAX_DAYS) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Please choose a date range of at most ' . self::MY_MAX_DAYS . ' days.',
                ], 422);
            }

            /** @var User $user */
            $user = $request->user();
            $employee = $user->employee_information()->first(['id']);

            $dates = [];
            for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
                $dates[] = $day->toDateString();
            }

            $shifts = array_fill_keys($dates, null);

            if ($employee) {
                $assignments = EmployeeSchedule::query()
                    ->with('schedule_template')
                    ->where('employee_id', $employee->id)
                    // Only Approved schedules are official
                    ->where(function ($q) {
                        $q->whereNull('schedule_batch_id')
                            ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
                    })
                    ->where(function ($q) use ($from, $to) {
                        $q->where(function ($w) use ($to) {
                            $w->whereNull('schedule_date')->whereDate('effective_date', '<=', $to->toDateString());
                        })->orWhere(function ($w) use ($from, $to) {
                            $w->whereNotNull('schedule_date')
                                ->whereBetween('schedule_date', [$from->toDateString(), $to->toDateString()]);
                        });
                    })
                    ->orderBy('effective_date')
                    ->orderBy('id')
                    ->get();

                $carried = $assignments->filter(fn (EmployeeSchedule $a) => $a->schedule_date === null)->values()->all();

                // A later row for the same day replaces the earlier one
                $perDay = [];
                foreach ($assignments as $assignment) {
                    if ($assignment->schedule_date !== null) {
                        $perDay[$assignment->schedule_date->format('Y-m-d')] = $assignment;
                    }
                }

                $pointer = -1; // index of the newest carried schedule that is already in effect

                foreach ($dates as $date) {
                    while (isset($carried[$pointer + 1]) && $carried[$pointer + 1]->effective_date->format('Y-m-d') <= $date) {
                        $pointer++;
                    }

                    $assignment = $perDay[$date] ?? ($pointer >= 0 ? $carried[$pointer] : null);
                    $template = $assignment?->schedule_template;

                    if ($template) {
                        $time = $this->clock($template->schedule_from) . ' - ' . $this->clock($template->schedule_to);

                        $shifts[$date] = [
                            'id'            => $template->id,
                            'schedule_name' => $template->schedule_name,
                            'shift'         => $template->shift,
                            'schedule_from' => substr((string) $template->schedule_from, 0, 5),
                            'schedule_to'   => substr((string) $template->schedule_to, 0, 5),
                            'time'          => $time,
                        ];
                    }
                }
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your schedule retrieved successfully.',
                'data'    => [
                    'date_from'   => $from->toDateString(),
                    'date_to'     => $to->toDateString(),
                    'has_profile' => (bool) $employee,
                    'days'        => array_map(
                        fn (string $date) => ['date' => $date, 'shift' => $shifts[$date]],
                        $dates,
                    ),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    // "20:44:00" -> "8:44 PM"
    private function clock(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('g:i A') : '';
    }

    private function ownerName(?User $user): string
    {
        if (! $user) {
            return 'Unknown';
        }

        return implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
            $user->suffix,
        ]));
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function failed(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}