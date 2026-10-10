<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Admin\ScheduleBatchController as AdminScheduleBatchController;
use App\Http\Requests\Admin\ScheduleBatchReviewRequest;
use App\Models\ScheduleBatch;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * HR: schedule requests (batches) submitted by heads.
 *
 * index and show are shared with the admin controller (ScheduleBatchPolicy lets HR view all).
 * approve and reject are written here so the audit log is_override flag is only set when an
 * admin reviews (HR reviewing a head's request is a normal review, not an override).
 *
 * ScheduleBatchPolicy::review decides who may review which request:
 *  - nobody reviews their own request
 *  - HR reviews requests from heads (anyone who is not HR)
 *  - HR's own schedule request waits for the admin override
 */
class ScheduleBatchController extends AdminScheduleBatchController
{
    private const REVIEW_MODULE = 'schedule';

    private const REVIEW_RELATIONS = [
        'department:id,department_name',
        'unit_section:id,unit_section_name',
        'creator:id,first_name,middle_name,last_name,suffix,user_role',
        'reviewer:id,first_name,middle_name,last_name,suffix,user_role',
    ];

    /**
     * PUT /hr/schedule-batches/{schedule_batch}/approve   body: { remark? }
     */
    public function approve(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        return $this->decide($request, $schedule_batch, ScheduleBatch::STATUS_APPROVED, 'approved');
    }

    /**
     * PUT /hr/schedule-batches/{schedule_batch}/reject   body: { remark }
     */
    public function reject(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch): JsonResponse
    {
        return $this->decide($request, $schedule_batch, ScheduleBatch::STATUS_REJECTED, 'rejected');
    }

    private function decide(ScheduleBatchReviewRequest $request, ScheduleBatch $schedule_batch, string $status, string $action): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($request, $schedule_batch, $status, $action) {
                // Lock the row so two reviewers cannot decide the same request
                $batch = ScheduleBatch::query()->lockForUpdate()->findOrFail($schedule_batch->id);

                if ($batch->status !== ScheduleBatch::STATUS_SUBMITTED) {
                    return response()->json([
                        'status'  => 0,
                        'message' => 'Only submitted schedule requests can be reviewed. This one is ' . $batch->status . '.',
                    ], 409);
                }

                $this->authorize('review', $batch);

                $remark = trim((string) $request->input('remark')) ?: null;

                $batch->update([
                    'status'        => $status,
                    'reviewed_by'   => $request->user()->id,
                    'reviewed_at'   => now(),
                    'review_remark' => $remark,
                ]);

                // An override only when an admin steps in (never for HR's normal review)
                AuditTrail::record(
                    $request, self::REVIEW_MODULE, $action, $batch,
                    ['status' => ScheduleBatch::STATUS_SUBMITTED],
                    ['status' => $status],
                    $remark, $request->user()->isAdmin(),
                );

                return $batch;
            });

            if ($result instanceof JsonResponse) {
                return $result;
            }

            $result->setAttribute('can_review', false);

            return response()->json([
                'status'  => 1,
                'message' => 'The schedule request has been ' . $action . '.',
                'data'    => $result->load(self::REVIEW_RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'You are not authorized to perform this action.',
            ], 403);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status'  => 0,
                'message' => 'server error',
            ], 500);
        }
    }
}