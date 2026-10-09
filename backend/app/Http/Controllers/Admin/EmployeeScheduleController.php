<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeScheduleRequest;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\ScheduleTemplate;
use App\Models\UnitSection;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Models\ScheduleBatch;
use App\Support\ScheduleScope;

class EmployeeScheduleController extends Controller
{
    use AuthorizesRequests;

    private const MAX_ROSTER_DAYS = 62;

    private const RELATIONS = [
        'employee_information.user:id,first_name,middle_name,last_name,suffix,email',
        'employee_information.department:id,department_name',
        'employee_information.unit_section:id,unit_section_name',
        'schedule_template',
    ];

    /**
     * GET /admin/employee-schedules
     *     ?department_id=&unit_section_id=&schedule_id=&search=&page=
     *     &date_from=YYYY-MM-DD&date_to=YYYY-MM-DD&date_mode=active|starts
     *
     * date_mode "active" (default): schedules that are in effect at some point
     *                               between date_from and date_to
     * date_mode "starts":           schedules whose effective date is inside the range
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', EmployeeSchedule::class);

            if ($invalid = $this->validateFilters($request)) {
                return $invalid;
            }

            $schedules = $this->filteredQuery($request)
                ->orderByDesc('employee_schedule.effective_date')
                ->orderByDesc('employee_schedule.id')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Employee schedules retrieved successfully.',
                'data'    => $schedules,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/employee-schedules/roster
     *     ?department_id=&unit_section_id=&schedule_id=&search=&page=&per_page=
     *     &date_from=YYYY-MM-DD&date_to=YYYY-MM-DD&date_mode=active|starts
     *
     * The schedule board: one row per employee, one column per day.
     * Without a date range the current month is used (at most 62 days).
     *
     * date_mode "active" (default): a day shows the schedule in effect that day (it carries
     *                               forward until the employee's next schedule starts)
     * date_mode "starts":           a day shows a shift only when a schedule starts on that day
     * A day without a schedule is "OFF" (null in "cells").
     */
    public function roster(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', EmployeeSchedule::class);

            if ($invalid = $this->validateFilters($request)) {
                return $invalid;
            }

            $range = $this->rosterRange($request);

            if ($range instanceof JsonResponse) {
                return $range;
            }

            $roster = $this->buildRoster($request, $range[0], $range[1]);

            $perPage = max(1, min(100, $request->integer('per_page', 15)));
            $total = count($roster['rows']);
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min(max(1, $request->integer('page', 1)), $lastPage);

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule roster retrieved successfully.',
                'data'    => [
                    'label'        => $roster['label'],
                    'date_from'    => $range[0]->toDateString(),
                    'date_to'      => $range[1]->toDateString(),
                    'dates'        => $roster['dates'],
                    'schedules'    => $roster['schedules'],
                    'rows'         => array_slice($roster['rows'], ($page - 1) * $perPage, $perPage),
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => $perPage,
                    'total'        => $total,
                ],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/employee-schedules/export  (same filters as the roster, no pagination)
     * Downloads the schedule board as a CSV file:
     *
     *   Department: All Departments
     *   Date Range: 2026-10-01 to 2026-10-31
     *   (blank row)
     *   Employee Name,Oct-01,Oct-02,...
     *   "BAGUIO, JULIUS V.",OFF,(3) 8:44 PM - 8:44 AM,...
     */
    public function export(Request $request): JsonResponse|StreamedResponse
    {
        try {
            $this->authorize('viewAny', EmployeeSchedule::class);

            if ($invalid = $this->validateFilters($request)) {
                return $invalid;
            }

            $range = $this->rosterRange($request);

            if ($range instanceof JsonResponse) {
                return $range;
            }

            [$from, $to] = $range;
            $roster = $this->buildRoster($request, $from, $to);
            $labels = collect($roster['schedules'])->pluck('label', 'id');

            $filename = 'schedule_' . $from->toDateString() . '_to_' . $to->toDateString() . '.csv';

            return response()->streamDownload(function () use ($roster, $labels, $from, $to) {
                $out = fopen('php://output', 'w');

                // UTF-8 BOM so Excel shows accents (ñ, é) correctly
                fwrite($out, "\xEF\xBB\xBF");

                $width = count($roster['dates']) + 1;
                $padded = fn (array $row) => array_pad($row, $width, '');

                $this->putCsvRow($out, $padded(['Department: ' . $roster['label']]));
                $this->putCsvRow($out, $padded(['Date Range: ' . $from->toDateString() . ' to ' . $to->toDateString()]));
                $this->putCsvRow($out, $padded([]));

                $this->putCsvRow($out, [
                    'Employee Name',
                    ...array_map(fn (string $date) => Carbon::parse($date)->format('M-d'), $roster['dates']),
                ]);

                foreach ($roster['rows'] as $row) {
                    $this->putCsvRow($out, [
                        $row['name'],
                        ...array_map(fn ($id) => $id === null ? 'OFF' : ($labels[$id] ?? 'OFF'), $row['cells']),
                    ]);
                }

                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/employee-schedules/employees
     *
     * data       = active employees that can be assigned a schedule
     *              (ids are employee_information ids)
     * incomplete = active users with no Employment Details saved yet,
     *              so the UI can tell the admin why they are missing
     */
    public function employees(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', EmployeeSchedule::class);

            // Admin may only ASSIGN schedules inside a department / unit they head
            $scope = new ScheduleScope($request->user());

            $employees = EmployeeInformation::query()
                ->with(['user:id,first_name,middle_name,last_name,suffix'])
                ->whereHas('user', function ($query) {
                    $query->where('status', User::STATUS_ACTIVE);
                })
                ->get()
                ->sortBy(fn ($e) => strtolower(($e->user->last_name ?? '') . ' ' . ($e->user->first_name ?? '')))
                ->values()
                ->map(fn ($e) => [
                    'id'              => $e->id,
                    'employment_id'   => $e->employment_id,
                    'name'            => $this->userName($e->user),
                    'department_id'   => $e->department_id,
                    'unit_section_id' => $e->unit_section_id,
                    'assignable'      => $scope->covers($e->department_id, $e->unit_section_id),
                ]);

            // The admin account itself is skipped to keep this list useful
            $incomplete = User::query()
                ->where('status', User::STATUS_ACTIVE)
                ->where('user_role', '!=', User::ROLE_ADMIN)
                ->whereDoesntHave('employee_information')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix'])
                ->map(fn ($u) => [
                    'user_id' => $u->id,
                    'name'    => $this->userName($u),
                ])
                ->values();

            return response()->json([
                'status'     => 1,
                'message'    => 'Employees retrieved successfully.',
                'data'       => $employees,
                'incomplete' => $incomplete,
                'scope'      => $scope->summary(),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /admin/employee-schedules
     */
    public function store(EmployeeScheduleRequest $request): JsonResponse
    {
        try {
            $this->authorize('create', EmployeeSchedule::class);

            $schedule = EmployeeSchedule::create($request->validated())->load(self::RELATIONS);

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule has been assigned to ' . $this->scheduleOwner($schedule) . ' successfully.',
                'data'    => $schedule,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/employee-schedules/{employee_schedule}
     */
    public function show(EmployeeSchedule $employee_schedule): JsonResponse
    {
        try {
            if (! $employee_schedule->exists) {
                return $this->notFound();
            }

            $this->authorize('view', $employee_schedule);

            return response()->json([
                'status'  => 1,
                'message' => 'Employee schedule retrieved successfully.',
                'data'    => $employee_schedule->load(self::RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT|PATCH /admin/employee-schedules/{employee_schedule}
     */
    public function update(EmployeeScheduleRequest $request, EmployeeSchedule $employee_schedule): JsonResponse
    {
        try {
            if (! $employee_schedule->exists) {
                return $this->notFound();
            }

            $this->authorize('update', $employee_schedule);
            if ($blocked = $this->outOfScope($request, $employee_schedule)) {
                return $blocked;
            }

            $employee_schedule->update($request->validated());
            $employee_schedule->load(self::RELATIONS);

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule for ' . $this->scheduleOwner($employee_schedule) . ' has been updated successfully.',
                'data'    => $employee_schedule,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /admin/employee-schedules/{employee_schedule}
     */
    public function destroy(EmployeeSchedule $employee_schedule): JsonResponse
    {
        try {
            if (! $employee_schedule->exists) {
                return $this->notFound();
            }

            $this->authorize('delete', $employee_schedule);
            if ($blocked = $this->outOfScope($request, $employee_schedule)) {
                return $blocked;
            }

            $employee_schedule->load(self::RELATIONS);
            $owner = $this->scheduleOwner($employee_schedule);
            $employee_schedule->delete();

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule for ' . $owner . ' has been removed successfully.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Filters shared by the table and the CSV export.
     */
    private function filteredQuery(Request $request): Builder
    {
        return EmployeeSchedule::query()
            ->with(self::RELATIONS)
            // The date the employee's next schedule starts (null = this one has no end date)
            ->addSelect(['next_effective_date' => $this->nextEffectiveDate()])
            ->when($request->filled('schedule_id'), function ($query) use ($request) {
                $query->where('employee_schedule.schedule_id', $request->schedule_id);
            })
            ->tap(fn ($query) => $this->officialOnly($query))
            ->when($request->filled('department_id'), function ($query) use ($request) {
                $query->whereHas('employee_information', function ($e) use ($request) {
                    $e->where('department_id', $request->department_id);
                });
            })
            ->when($request->filled('unit_section_id'), function ($query) use ($request) {
                $query->whereHas('employee_information', function ($e) use ($request) {
                    $e->where('unit_section_id', $request->unit_section_id);
                });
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
                $this->applyDateRange(
                    $query,
                    $request->date_from,
                    $request->date_to,
                    $request->input('date_mode', 'active')
                );
            });
    }

    private function nextEffectiveDate(): QueryBuilder
    {
        return DB::table('employee_schedule as next_schedule')
            ->select('next_schedule.effective_date')
            ->whereColumn('next_schedule.employee_id', 'employee_schedule.employee_id')
            ->whereColumn('next_schedule.effective_date', '>', 'employee_schedule.effective_date')
            ->orderBy('next_schedule.effective_date')
            ->limit(1);
    }

    private function applyDateRange(Builder $query, string $from, string $to, string $mode): void
    {
        if ($mode === 'starts') {
            // The schedule's effective date is inside the range
            $query->whereBetween('employee_schedule.effective_date', [$from, $to]);

            return;
        }

        // In effect during the range: it started on or before the range ends,
        // and the employee's next schedule did not already replace it before the range begins
        $query->where('employee_schedule.effective_date', '<=', $to)
            ->whereNotExists(function ($sub) use ($from) {
                $sub->select(DB::raw(1))
                    ->from('employee_schedule as newer')
                    ->whereColumn('newer.employee_id', 'employee_schedule.employee_id')
                    ->whereColumn('newer.effective_date', '>', 'employee_schedule.effective_date')
                    ->where('newer.effective_date', '<=', $from);
            });
    }

    /**
     * Returns a 422 response when the date filters are invalid, otherwise null.
     */
    private function validateFilters(Request $request): ?JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date_from' => ['nullable', 'date_format:Y-m-d', 'required_with:date_to'],
            'date_to'   => ['nullable', 'date_format:Y-m-d', 'required_with:date_from', 'after_or_equal:date_from'],
            'date_mode' => ['nullable', Rule::in(['active', 'starts'])],
        ], [
            'date_from.date_format'    => 'The start date must use the format YYYY-MM-DD.',
            'date_to.date_format'      => 'The end date must use the format YYYY-MM-DD.',
            'date_to.after_or_equal'   => 'The end date must be on or after the start date.',
            'date_from.required_with'  => 'Please provide both a start date and an end date.',
            'date_to.required_with'    => 'Please provide both a start date and an end date.',
            'date_mode.in'             => 'The date mode must be "active" or "starts".',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 0,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        return null;
    }

    /**
     * The roster / CSV date range. Defaults to the current month, at most 62 days.
     *
     * @return array{0: Carbon, 1: Carbon}|JsonResponse
     */
    private function rosterRange(Request $request): array|JsonResponse
    {
        $from = $request->filled('date_from')
            ? Carbon::createFromFormat('Y-m-d', $request->date_from)->startOfDay()
            : Carbon::now()->startOfMonth()->startOfDay();

        $to = $request->filled('date_to')
            ? Carbon::createFromFormat('Y-m-d', $request->date_to)->startOfDay()
            : Carbon::now()->endOfMonth()->startOfDay();

        if ((int) $from->diffInDays($to) + 1 > self::MAX_ROSTER_DAYS) {
            return response()->json([
                'status'  => 0,
                'message' => 'Please choose a date range of at most ' . self::MAX_ROSTER_DAYS . ' days.',
            ], 422);
        }

        return [$from, $to];
    }

    /**
     * Builds the schedule board for the current filters (all pages).
     *
     * "cells" has one entry per date: the schedule template id, or null when the employee is OFF.
     *
     * @return array{label: string, dates: array<int, string>, schedules: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>}
     */
    private function buildRoster(Request $request, Carbon $from, Carbon $to): array
    {
        $mode = $request->input('date_mode', 'active');

        $dates = [];
        for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        $employees = EmployeeInformation::query()
            ->with([
                'user:id,first_name,middle_name,last_name,suffix',
                'department:id,department_name',
                'unit_section:id,unit_section_name',
            ])
            ->whereHas('user', function ($query) {
                $query->where('status', User::STATUS_ACTIVE);
            })
            ->when($request->filled('department_id'), function ($query) use ($request) {
                $query->where('department_id', $request->department_id);
            })
            ->when($request->filled('unit_section_id'), function ($query) use ($request) {
                $query->where('unit_section_id', $request->unit_section_id);
            })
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
            ->get()
            ->sortBy(fn ($e) => strtolower(($e->user->last_name ?? '') . ' ' . ($e->user->first_name ?? '')))
            ->values();

        $assignments = EmployeeSchedule::query()
            ->with('schedule_template')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('effective_date', '<=', $to->toDateString())
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id');

        $filterTemplate = $request->filled('schedule_id') ? (int) $request->schedule_id : null;

        $templates = [];
        $rows = [];

        foreach ($employees as $employee) {
            $list = $assignments->get($employee->id, collect())->values()->all();

            $byDate = [];
            if ($mode === 'starts') {
                foreach ($list as $assignment) {
                    // a later assignment on the same date replaces the earlier one
                    $byDate[$assignment->effective_date->format('Y-m-d')] = $assignment;
                }
            }

            $cells = [];
            $pointer = -1; // index of the newest assignment that is already in effect

            foreach ($dates as $date) {
                if ($mode === 'starts') {
                    $assignment = $byDate[$date] ?? null;
                } else {
                    while (isset($list[$pointer + 1]) && $list[$pointer + 1]->effective_date->format('Y-m-d') <= $date) {
                        $pointer++;
                    }
                    $assignment = $pointer >= 0 ? $list[$pointer] : null;
                }

                $template = $assignment?->schedule_template;

                if ($template) {
                    $templates[$template->id] = $template;
                }

                $cells[] = $template?->id;
            }

            if ($filterTemplate !== null && ! in_array($filterTemplate, $cells, true)) {
                continue;
            }

            $rows[] = [
                'employee_id'   => $employee->id,
                'employment_id' => $employee->employment_id,
                'name'          => $this->rosterName($employee->user),
                'department'    => $employee->department?->department_name,
                'unit_section'  => $employee->unit_section?->unit_section_name,
                'cells'         => $cells,
            ];
        }

        $schedules = collect($templates)
            ->map(function (ScheduleTemplate $t) {
                $time = $this->timeLabel($t->schedule_from) . ' - ' . $this->timeLabel($t->schedule_to);

                return [
                    'id'            => $t->id,
                    'schedule_name' => $t->schedule_name,
                    'shift'         => $t->shift,
                    'time'          => $time,
                    'label'         => '(' . $t->id . ') ' . $time,
                ];
            })
            ->values()
            ->all();

        return [
            'label'     => $this->rosterLabel($request),
            'dates'     => $dates,
            'schedules' => $schedules,
            'rows'      => $rows,
        ];
    }

    private function rosterLabel(Request $request): string
    {
        $department = $request->filled('department_id')
            ? Department::query()->find($request->department_id)?->department_name
            : null;

        if (! $department) {
            return 'All Departments';
        }

        $unit = $request->filled('unit_section_id')
            ? UnitSection::query()->find($request->unit_section_id)?->unit_section_name
            : null;

        return $unit ? $department . ' - ' . $unit : $department;
    }

    // "20:44:00" -> "8:44 PM"
    private function timeLabel(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('g:i A') : '';
    }

    // "BAGUIO, JULIUS V." (last name, first name, middle initial)
    private function rosterName(?User $user): string
    {
        if (! $user) {
            return 'Unknown';
        }

        $middle = trim((string) $user->middle_name);
        $initial = $middle !== '' ? ' ' . mb_strtoupper(mb_substr($middle, 0, 1)) . '.' : '';
        $last = trim($user->last_name . ($user->suffix ? ' ' . $user->suffix : ''));

        return $last . ', ' . $user->first_name . $initial;
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string|null>  $values
     */
    private function putCsvRow($handle, array $values): void
    {
        // The explicit empty $escape argument avoids the PHP 8.4 fputcsv deprecation
        fputcsv($handle, array_map(fn ($value) => $this->csvCell($value), $values), ',', '"', '', "\r\n");
    }

    /**
     * Stops spreadsheet apps from running a cell as a formula (CSV injection).
     */
    private function csvCell(?string $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    private function userName(?User $user): string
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

    private function scheduleOwner(EmployeeSchedule $schedule): string
    {
        return $this->userName($schedule->employee_information?->user);
    }
        /**
     * Admin may only change schedules of employees in a department / unit they head.
     */
    private function outOfScope(Request $request, EmployeeSchedule $schedule): ?JsonResponse
    {
        $employee = $schedule->employee_information()->first(['id', 'department_id', 'unit_section_id']);

        if ($employee && ! (new ScheduleScope($request->user()))->covers($employee->department_id, $employee->unit_section_id)) {
            return response()->json([
                'status'  => 0,
                'message' => 'You can only change schedules of employees in a department or unit you head.',
            ], 403);
        }

        return null;
    }

    /**
     * Only Approved schedules are official: rows that belong to a schedule request
     * count only once that request is approved. Rows assigned directly always count.
     */
    private function officialOnly(Builder $query): void
    {
        $query->where(function ($q) {
            $q->whereNull('employee_schedule.schedule_batch_id')
                ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
        });
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'Employee schedule not found.',
        ], 404);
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