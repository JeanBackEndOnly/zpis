<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduleBatchReviewRequest;
use App\Models\ScheduleBatch;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Schedule requests (batches) submitted by heads or HR.
 * Admin can view all of them. Approve / reject is the admin override for HR's OWN schedule:
 * ScheduleBatchPolicy::review decides who may review which request.
 */
class ScheduleBatchController extends Controller
{
    use AuthorizesRequests;

    private const AUDIT_MODULE = 'schedule';

    private const LIST_RELATIONS = [
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'creator:id,first_name,middle_name,last_name,suffix,user_role',
        'reviewer:id,first_name,middle_name,last_name,suffix,user_role',
    ];

    /**
     * GET /admin/schedule-batches?status=&department_id=&unit_section_id=&override=1&page=
     * override=1 -> only requests the admin may review (HR's own schedules waiting for review)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', ScheduleBatch::class);

            $user = $request->user();

            $batches = ScheduleBatch::query()
                ->with(self::LIST_RELATIONS)
                ->withCount('employee_schedules')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
                ->when($request->filled('unit_section_id'), fn ($q) => $q->where('unit_section_id', $request->unit_section_id))
                ->when($request->boolean('override'), function ($query) use ($user) {
                    $query->where('status', ScheduleBatch::STATUS_SUBMITTED)
                        ->where('created_by', '!=', $user->id)
                        ->whereHas('creator', fn ($c) => $c->where('user_role', 'hr'));
                })
                ->orderByRaw("FIELD(status, 'submitted', 'draft', 'rejected', 'approved')")
                ->orderByDesc('period_start')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            $batches->getCollection()->transform(function (ScheduleBatch $batch) use ($user) {
                $batch->setAttribute('can_review', $user->can('review', $batch));

                return $batch;
            });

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
     * GET /admin/schedule-batches/{schedule_batch}
     * The request with every employee schedule inside it.
     */
    public function show(Request $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        try {
            $this->authorize('view', $schedule_batch);

            $schedule_batch->load([
                ...self::LIST_RELATIONS,
                'employee_schedules' => fn ($q) => $q->orderBy('schedule_date')->orderBy('effective_date')->orderBy('id'),
                'employee_schedules.employee_information.user:id,first_name,middle_name,last_name,suffix',
                'employee_schedules.schedule_template',
            ]);

            $schedule_batch->setAttribute('can_review', $request->user()->can('review', $schedule_batch));

            return response()->json([
                'status'  => 1,
                'message' => 'Schedule request retrieved successfully.',
                'data'    => $schedule_batch,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/schedule-batches/{schedule_batch}/approve   body: { remark? }
     */
    public function approve(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        return $this->review($request, $schedule_batch, ScheduleBatch::STATUS_APPROVED, 'approved');
    }

    /**
     * PUT /admin/schedule-batches/{schedule_batch}/reject   body: { remark }
     */
    public function reject(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        return $this->review($request, $schedule_batch, ScheduleBatch::STATUS_REJECTED, 'rejected');
    }

    private function review(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch, string $status, string $action): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($request, $schedule_batch, $status, $action) {
                // Lock the row so two reviewers cannot decide the same request
                $batch = ScheduleBatch::query()->lockForUpdate()->findOrFail($schedule_batch->id);

                if ($batch->status !== ScheduleBatch::STATUS_SUBMITTED) {
                    return $this->conflict('Only submitted schedule requests can be reviewed. This one is ' . $batch->status . '.');
                }

                $this->authorize('review', $batch);

                $remark = trim((string) $request->input('remark')) ?: null;

                $batch->update([
                    'status'        => $status,
                    'reviewed_by'   => $request->user()->id,
                    'reviewed_at'   => now(),
                    'review_remark' => $remark,
                ]);

                // Admin acts here only as the override for HR's own schedule
                AuditTrail::record(
                    $request, self::AUDIT_MODULE, $action, $batch,
                    ['status' => ScheduleBatch::STATUS_SUBMITTED],
                    ['status' => $status],
                    $remark, true,
                );

                return $batch;
            });

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return response()->json([
                'status'  => 1,
                'message' => 'The schedule request has been ' . $action . '.',
                'data'    => $result->load(self::LIST_RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $message,
        ], 409);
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