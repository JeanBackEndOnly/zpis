<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\ScheduleScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Head > Scheduling > Schedule Requests (Role-Permission Matrix).
 *
 *  - A Head creates a schedule request for the department / unit section they head
 *    (ScheduleScope: head_employee_id of the department or unit section).
 *  - Flow: Draft -> Submitted -> Approved or Rejected (with a remark) by HR.
 *  - A Head edits and resubmits a request while it is a Draft or was Rejected.
 *  - Only Approved schedules are official (the "My Schedule" pages ignore the rest).
 *
 * GET    /head/schedule-requests/options
 * GET    /head/schedule-requests
 * POST   /head/schedule-requests
 * GET    /head/schedule-requests/{schedule_batch}
 * PUT    /head/schedule-requests/{schedule_batch}            (change the period)
 * PUT    /head/schedule-requests/{schedule_batch}/entries    (save the shifts)
 * PUT    /head/schedule-requests/{schedule_batch}/submit
 * DELETE /head/schedule-requests/{schedule_batch}            (discard a Draft)
 */
class ScheduleRequestController extends Controller
{
    use AuthorizesRequests;

    private const AUDIT_MODULE = 'schedule';

    private const MAX_DAYS = 62;

    private const RELATIONS = [
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'reviewer:id,first_name,middle_name,last_name,suffix,user_role',
    ];

    /**
     * GET /head/schedule-requests/options
     * The departments / unit sections this Head heads and the schedule templates to pick from.
     */
    public function options(Request $request): JsonResponse
    {
        try {
            $this->authorize('create', ScheduleBatch::class);

            return response()->json([
                'status'  => 1,
                'message' => 'Options retrieved successfully.',
                'data'    => [
                    'scope'     => (new ScheduleScope($request->user()))->summary(),
                    'templates' => $this->templates(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /head/schedule-requests?status=&page=
     * Only the requests the signed-in Head created.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('create', ScheduleBatch::class);

            $batches = ScheduleBatch::query()
                ->with(self::RELATIONS)
                ->withCount('employee_schedules')
                ->where('created_by', $request->user()->id)
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->orderByRaw("FIELD(status, 'rejected', 'draft', 'submitted', 'approved')")
                ->orderByDesc('period_start')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            $batches->getCollection()->transform(fn (ScheduleBatch $batch) => $this->withFlags($batch));

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule requests retrieved successfully.',
                'data'    => $batches,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /head/schedule-requests   body: { department_id, unit_section_id?, period_start, period_end }
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $this->authorize('create', ScheduleBatch::class);

            $scope = new ScheduleScope($request->user());

            if ($scope->isEmpty()) {
                return $this->unprocessable('You are not assigned as the head of a department or unit section yet. Please contact HR or an administrator.');
            }

            $validator = Validator::make($request->all(), [
                'department_id'   => ['required', 'integer', 'exists:departments,id'],
                'unit_section_id' => ['nullable', 'integer', 'exists:unit_section,id'],
                'period_start'    => ['required', 'date_format:Y-m-d'],
                'period_end'      => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            ], $this->messages());

            $validator->after(function ($v) use ($request, $scope) {
                if ($v->errors()->isNotEmpty()) {
                    return;
                }

                $this->checkTarget($v, $request, $scope);
                $this->checkPeriod($v, $request->period_start, $request->period_end);
            });

            if ($validator->fails()) {
                return $this->invalid($validator);
            }

            $batch = DB::transaction(function () use ($request) {
                $batch = ScheduleBatch::create([
                    'department_id'   => $request->integer('department_id'),
                    'unit_section_id' => $request->filled('unit_section_id') ? $request->integer('unit_section_id') : null,
                    'period_start'    => $request->period_start,
                    'period_end'      => $request->period_end,
                    'status'          => ScheduleBatch::STATUS_DRAFT,
                    'created_by'      => $request->user()->id,
                ]);

                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'created', $batch, null,
                    [
                        'status'       => ScheduleBatch::STATUS_DRAFT,
                        'period_start' => $request->period_start,
                        'period_end'   => $request->period_end,
                    ],
                );

                return $batch;
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule request created as a draft.',
                'data'    => $this->withFlags($batch->load(self::RELATIONS)),
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /head/schedule-requests/{schedule_batch}
     * The request, the employees it covers, the templates and every shift saved so far.
     */
    public function show(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('view', $schedule_batch);

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule request retrieved successfully.',
                'data'    => $this->detail($schedule_batch),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /head/schedule-requests/{schedule_batch}   body: { period_start, period_end }
     * Only while the request is a Draft or Rejected.
     */
    public function update(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('update', $schedule_batch);

            $validator = Validator::make($request->all(), [
                'period_start' => ['required', 'date_format:Y-m-d'],
                'period_end'   => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            ], $this->messages());

            $validator->after(function ($v) use ($request, $schedule_batch) {
                if ($v->errors()->isNotEmpty()) {
                    return;
                }

                $this->checkPeriod($v, $request->period_start, $request->period_end);

                $outside = $schedule_batch->employee_schedules()
                    ->where(function ($q) use ($request) {
                        $q->whereDate('schedule_date', '<', $request->period_start)
                            ->orWhereDate('schedule_date', '>', $request->period_end);
                    })
                    ->count();

                if ($outside > 0) {
                    $v->errors()->add(
                        'period_start',
                        'Some saved shifts fall outside the new period. Clear them first, then change the period.'
                    );
                }
            });

            if ($validator->fails()) {
                return $this->invalid($validator);
            }

            $old = [
                'period_start' => $schedule_batch->period_start?->format('Y-m-d'),
                'period_end'   => $schedule_batch->period_end?->format('Y-m-d'),
            ];

            $schedule_batch->update([
                'period_start' => $request->period_start,
                'period_end'   => $request->period_end,
            ]);

            AuditTrail::record(
                $request, self::AUDIT_MODULE, 'updated', $schedule_batch, $old,
                ['period_start' => $request->period_start, 'period_end' => $request->period_end],
            );

            return response()->json([
                'status'  => 1,
                'message' => 'The period has been updated.',
                'data'    => $this->detail($schedule_batch->fresh()),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /head/schedule-requests/{schedule_batch}/entries
     * body: { entries: [{ employee_id, schedule_date, schedule_id|null }] }
     *
     * Saves the changed shifts. schedule_id = null clears that employee's shift on that day (OFF).
     * Only while the request is a Draft or Rejected.
     */
    public function saveEntries(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('update', $schedule_batch);

            $validator = Validator::make($request->all(), [
                'entries'                 => ['required', 'array', 'min:1', 'max:5000'],
                'entries.*.employee_id'   => ['required', 'integer'],
                'entries.*.schedule_date' => ['required', 'date_format:Y-m-d'],
                'entries.*.schedule_id'   => ['nullable', 'integer', 'exists:schedule_template,id'],
            ], [
                'entries.required'                 => 'There is nothing to save.',
                'entries.*.employee_id.required'   => 'Each shift needs an employee.',
                'entries.*.schedule_date.required' => 'Each shift needs a date.',
                'entries.*.schedule_date.date_format' => 'Dates must use the format YYYY-MM-DD.',
                'entries.*.schedule_id.exists'     => 'One of the selected schedules does not exist.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator);
            }

            $entries = collect($request->input('entries'));
            $start = $schedule_batch->period_start->format('Y-m-d');
            $end = $schedule_batch->period_end->format('Y-m-d');

            // Employees this request covers (department / unit section of the request)
            $allowed = $this->batchEmployees($schedule_batch)->keyBy('id');

            foreach ($entries as $entry) {
                if (! $allowed->has((int) $entry['employee_id'])) {
                    return $this->unprocessable('One of the employees does not belong to this department or unit section.');
                }

                if ($entry['schedule_date'] < $start || $entry['schedule_date'] > $end) {
                    return $this->unprocessable('Every shift must be inside the period ' . $start . ' to ' . $end . '.');
                }
            }

            // A day can have only one schedule: refuse days another schedule already covers
            $conflicts = $this->conflicts($schedule_batch, $entries->filter(fn ($e) => $e['schedule_id'] !== null), $allowed);

            if ($conflicts) {
                return $this->unprocessable(
                    'Some employees already have a schedule on those days: ' . implode('; ', array_slice($conflicts, 0, 5))
                    . (count($conflicts) > 5 ? '; and ' . (count($conflicts) - 5) . ' more.' : '.')
                );
            }

            $changed = DB::transaction(function () use ($schedule_batch, $entries) {
                // Lock the request so it cannot be submitted while shifts are saved
                $batch = ScheduleBatch::query()->lockForUpdate()->findOrFail($schedule_batch->id);

                if (! in_array($batch->status, [ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_REJECTED], true)) {
                    return null;
                }

                $count = 0;

                foreach ($entries as $entry) {
                    $existing = EmployeeSchedule::query()
                        ->where('schedule_batch_id', $batch->id)
                        ->where('employee_id', $entry['employee_id'])
                        ->whereDate('schedule_date', $entry['schedule_date'])
                        ->first();

                    if ($entry['schedule_id'] === null) {
                        if ($existing) {
                            $existing->delete();
                            $count++;
                        }

                        continue;
                    }

                    if ($existing) {
                        if ((int) $existing->schedule_id !== (int) $entry['schedule_id']) {
                            $existing->update(['schedule_id' => $entry['schedule_id']]);
                            $count++;
                        }

                        continue;
                    }

                    EmployeeSchedule::create([
                        'employee_id'       => $entry['employee_id'],
                        'schedule_id'       => $entry['schedule_id'],
                        'effective_date'    => $entry['schedule_date'],
                        'schedule_date'     => $entry['schedule_date'],
                        'schedule_batch_id' => $batch->id,
                        'unit_section_id'   => $batch->unit_section_id,
                    ]);
                    $count++;
                }

                return $count;
            });

            if ($changed === null) {
                return $this->conflict('Only a Draft or Rejected schedule request can be edited. This one is ' . $schedule_batch->fresh()->status . '.');
            }

            if ($changed > 0) {
                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'updated', $schedule_batch, null,
                    ['shifts_changed' => $changed],
                );
            }

            return response()->json([
                'status'  => 1,
                'message' => $changed > 0 ? 'Your schedule has been saved.' : 'No changes were made.',
                'data'    => $this->detail($schedule_batch->fresh()),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /head/schedule-requests/{schedule_batch}/submit
     * Draft -> Submitted, or Rejected -> Submitted (resubmit). HR then approves or rejects.
     */
    public function submit(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('update', $schedule_batch);

            $result = DB::transaction(function () use ($request, $schedule_batch) {
                $batch = ScheduleBatch::query()->lockForUpdate()->findOrFail($schedule_batch->id);

                if (! in_array($batch->status, [ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_REJECTED], true)) {
                    return $this->conflict('Only a Draft or Rejected schedule request can be submitted. This one is ' . $batch->status . '.');
                }

                if (! $batch->employee_schedules()->exists()) {
                    return $this->unprocessable('Add at least one shift before submitting.');
                }

                $resubmitted = $batch->status === ScheduleBatch::STATUS_REJECTED;
                $previousRemark = $batch->review_remark;

                $batch->update([
                    'status'        => ScheduleBatch::STATUS_SUBMITTED,
                    'submitted_at'  => now(),
                    'reviewed_by'   => null,
                    'reviewed_at'   => null,
                    'review_remark' => null,
                ]);

                AuditTrail::record(
                    $request, self::AUDIT_MODULE, $resubmitted ? 'resubmitted' : 'submitted', $batch,
                    ['status' => $resubmitted ? ScheduleBatch::STATUS_REJECTED : ScheduleBatch::STATUS_DRAFT]
                        + ($previousRemark ? ['review_remark' => $previousRemark] : []),
                    ['status' => ScheduleBatch::STATUS_SUBMITTED],
                );

                return $batch;
            });

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your schedule request has been submitted for HR review.',
                'data'    => $this->detail($result->fresh()),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /head/schedule-requests/{schedule_batch}
     * Discards a Draft only (nothing official exists yet). Submitted / approved requests stay.
     */
    public function destroy(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('delete', $schedule_batch);

            DB::transaction(function () use ($request, $schedule_batch) {
                $batch = ScheduleBatch::query()->lockForUpdate()->findOrFail($schedule_batch->id);

                $batch->employee_schedules()->delete();

                AuditTrail::record(
                    $request, self::AUDIT_MODULE, 'discarded', $batch,
                    ['status' => $batch->status], null,
                );

                $batch->delete();
            });

            return response()->json([
                'status'  => 1,
                'message' => 'The draft has been discarded.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /* ------------------------------------------------------------ helpers */

    /**
     * Head scope rule: the department must be headed by this user, or the unit section must be.
     */
    private function checkTarget($validator, Request $request, ScheduleScope $scope): void
    {
        $departmentId = $request->integer('department_id');
        $unitId = $request->filled('unit_section_id') ? $request->integer('unit_section_id') : null;

        if ($unitId !== null) {
            $unit = \App\Models\UnitSection::query()->find($unitId);

            if (! $unit || (int) $unit->department_id !== $departmentId) {
                $validator->errors()->add('unit_section_id', 'The selected unit section does not belong to the selected department.');

                return;
            }
        }

        if (! $scope->covers($departmentId, $unitId)) {
            $validator->errors()->add(
                'department_id',
                'You can only create schedule requests for a department or unit section you head.'
            );
        }
    }

    private function checkPeriod($validator, string $start, string $end): void
    {
        $days = (int) Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;

        if ($days > self::MAX_DAYS) {
            $validator->errors()->add('period_end', 'A schedule request can cover at most ' . self::MAX_DAYS . ' days.');
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function templates(): array
    {
        return ScheduleTemplate::query()
            ->orderBy('schedule_name')
            ->get(['id', 'schedule_name', 'shift', 'schedule_from', 'schedule_to'])
            ->map(fn ($t) => [
                'id'            => $t->id,
                'schedule_name' => $t->schedule_name,
                'shift'         => $t->shift,
                'schedule_from' => substr((string) $t->schedule_from, 0, 5),
                'schedule_to'   => substr((string) $t->schedule_to, 0, 5),
            ])
            ->all();
    }

    /**
     * Active employees of the department (or unit section) the request is for.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function batchEmployees(ScheduleBatch $batch): Collection
    {
        return EmployeeInformation::query()
            ->with('user:id,first_name,middle_name,last_name,suffix')
            ->where('department_id', $batch->department_id)
            ->when($batch->unit_section_id, fn ($q) => $q->where('unit_section_id', $batch->unit_section_id))
            ->whereHas('user', fn ($q) => $q->where('status', User::STATUS_ACTIVE))
            ->get()
            ->sortBy(fn ($e) => strtolower(($e->user->last_name ?? '') . ' ' . ($e->user->first_name ?? '')))
            ->values()
            ->map(fn ($e) => [
                'id'            => $e->id,
                'employment_id' => $e->employment_id,
                'name'          => $this->userName($e->user),
            ]);
    }

    /**
     * Days where an employee already has a schedule that is not part of this request
     * (assigned directly, or inside another request that was not rejected).
     *
     * @param  Collection<int, array<string, mixed>>  $entries
     * @param  Collection<int, array<string, mixed>>  $employees  keyed by employee id
     * @return array<int, string>
     */
    private function conflicts(ScheduleBatch $batch, Collection $entries, Collection $employees): array
    {
        $messages = [];

        foreach ($entries->groupBy('employee_id') as $employeeId => $rows) {
            $dates = $rows->pluck('schedule_date')->unique()->values()->all();

            $taken = EmployeeSchedule::query()
                ->where('employee_id', $employeeId)
                ->where(function ($q) use ($batch) {
                    $q->whereNull('schedule_batch_id')
                        ->orWhere(function ($w) use ($batch) {
                            $w->where('schedule_batch_id', '!=', $batch->id)
                                ->whereHas('schedule_batch', fn ($b) => $b->where('status', '!=', ScheduleBatch::STATUS_REJECTED));
                        });
                })
                ->whereIn(DB::raw('COALESCE(schedule_date, effective_date)'), $dates)
                ->get()
                ->map(fn ($s) => ($s->schedule_date ?? $s->effective_date)->format('Y-m-d'))
                ->unique();

            foreach ($taken as $date) {
                $messages[] = ($employees[(int) $employeeId]['name'] ?? 'Employee') . ' on ' . $date;
            }
        }

        return $messages;
    }

    /**
     * The request with the employees it covers, the templates and every saved shift.
     *
     * @return array<string, mixed>
     */
    private function detail(ScheduleBatch $batch): array
    {
        $batch->load(self::RELATIONS)->loadCount('employee_schedules');

        $entries = $batch->employee_schedules()
            ->orderBy('schedule_date')
            ->get(['id', 'employee_id', 'schedule_id', 'schedule_date'])
            ->map(fn ($s) => [
                'id'            => $s->id,
                'employee_id'   => $s->employee_id,
                'schedule_id'   => $s->schedule_id,
                'schedule_date' => $s->schedule_date?->format('Y-m-d'),
            ])
            ->values();

        return [
            'batch'     => $this->withFlags($batch),
            'employees' => $this->batchEmployees($batch)->values(),
            'templates' => $this->templates(),
            'entries'   => $entries,
        ];
    }

    private function withFlags(ScheduleBatch $batch): ScheduleBatch
    {
        $batch->setAttribute('can_edit', in_array($batch->status, [ScheduleBatch::STATUS_DRAFT, ScheduleBatch::STATUS_REJECTED], true));
        $batch->setAttribute('can_discard', $batch->status === ScheduleBatch::STATUS_DRAFT);

        return $batch;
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

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'department_id.required'      => 'Please select a department or unit section.',
            'department_id.exists'        => 'The selected department does not exist.',
            'unit_section_id.exists'      => 'The selected unit section does not exist.',
            'period_start.required'       => 'The start date is required.',
            'period_start.date_format'    => 'The start date must use the format YYYY-MM-DD.',
            'period_end.required'         => 'The end date is required.',
            'period_end.date_format'      => 'The end date must use the format YYYY-MM-DD.',
            'period_end.after_or_equal'   => 'The end date must be on or after the start date.',
        ];
    }

    private function invalid($validator): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $validator->errors()->first(),
            'errors'  => $validator->errors(),
        ], 422);
    }

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => $message], 422);
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => $message], 409);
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