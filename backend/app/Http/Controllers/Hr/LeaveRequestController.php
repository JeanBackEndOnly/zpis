<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\LeaveDetailsRequest;
use App\Models\LeaveDetail;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * HR's OWN leave requests (Role-Permission Matrix: "Request and Cancel (own)").
 * Another HR user (Co-HR) reviews them in the HR Leave Requests page; the policy never lets
 * the owner approve their own request.
 */
class LeaveRequestController extends Controller
{
    use AuthorizesRequests;

    private const RELATIONS = ['leave_dates:id,leave_id,leave_date'];

    /**
     * GET /hr/leave-requests?leave_status=&page=
     * The logged-in HR user's own requests, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'leave_status' => ['nullable', Rule::in(LeaveDetail::STATUSES)],
            ]);

            $requests = LeaveDetail::query()
                ->with(self::RELATIONS)
                ->whereHas('employee_information', function ($query) use ($request) {
                    $query->where('user_id', $request->user()->id);
                })
                ->when($request->filled('leave_status'), function ($query) use ($request) {
                    $query->where('leave_status', $request->leave_status);
                })
                ->orderByDesc('request_date')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Leave requests retrieved successfully.',
                'data'    => $requests,
            ]);
        } catch (ValidationException $e) {
            throw $e; // Laravel turns this into a 422 JSON response
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /hr/leave-requests
     */
    public function store(LeaveDetailsRequest $request): JsonResponse
    {
        try {
            $employee = $request->user()->employee_information;

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your employment details have not been set up yet. Please contact HR.',
                ], 422);
            }

            $this->authorize('create', LeaveDetail::class);

            $data = $request->validated();
            $dates = collect($data['dates'])->unique()->sort()->values();

            $proofPath = null;
            if ($data['leave_type'] === LeaveDetail::TYPE_SICK && $request->hasFile('medical_proof')) {
                $proofPath = $request->file('medical_proof')->store('medical-proofs', 'local');
            }

            $leave = DB::transaction(function () use ($employee, $data, $dates, $proofPath) {
                $leave = LeaveDetail::create([
                    'employee_id'     => $employee->id,
                    'leave_type'      => $data['leave_type'],
                    'others_specify'  => $data['leave_type'] === LeaveDetail::TYPE_OTHERS
                        ? $data['others_specify']
                        : null,
                    'purpose'         => $data['purpose'],
                    'number_of_days'  => $dates->count(), // counted here, never trusted from the client
                    'contact'         => $data['contact'],
                    'medical_proof'   => $proofPath,
                    'section_head'    => $data['section_head'] ?? null,
                    'department_head' => $data['department_head'] ?? null,
                    'request_date'    => now()->toDateString(),
                    'leave_status'    => LeaveDetail::STATUS_PENDING,
                ]);

                $leave->leave_dates()->createMany(
                    $dates->map(fn ($date) => ['leave_date' => $date])->all()
                );

                return $leave;
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Your leave request has been submitted successfully.',
                'data'    => $leave->load(self::RELATIONS),
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /hr/leave-requests/{leave_detail}
     */
    public function show(LeaveDetail $leave_detail): JsonResponse
    {
        try {
            $this->authorize('view', $leave_detail);

            return response()->json([
                'status'  => 1,
                'message' => 'Leave request retrieved successfully.',
                'data'    => $leave_detail->load(self::RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /hr/leave-requests/{leave_detail}/cancel
     * Cancel instead of delete (matrix: "Cancel/Void instead of delete").
     *  - pending:  cancelled right away (nothing was deducted yet).
     *  - approved: a cancellation is REQUESTED and another HR user confirms it,
     *              which returns the credits.
     * Own requests only.
     */
    public function cancel(Request $request, LeaveDetail $leave_detail): JsonResponse
    {
        try {
            $this->authorize('cancel', $leave_detail);

            $approved = $leave_detail->leave_status === LeaveDetail::STATUS_APPROVED;

            $data = $request->validate([
                'reason' => [$approved ? 'required' : 'nullable', 'string', 'max:255'],
            ], [
                'reason.required' => 'Please tell HR why you want to cancel an approved leave.',
            ]);

            $result = DB::transaction(function () use ($request, $leave_detail, $data) {
                $leave = LeaveDetail::query()->lockForUpdate()->findOrFail($leave_detail->id);
                $old = $leave->leave_status;

                if ($old === LeaveDetail::STATUS_PENDING) {
                    $new = LeaveDetail::STATUS_CANCELLED;
                } elseif ($old === LeaveDetail::STATUS_APPROVED) {
                    $new = LeaveDetail::STATUS_CANCELLATION_REQUESTED;
                } else {
                    return null; // changed by someone else in the meantime
                }

                $leave->update([
                    'leave_status'  => $new,
                    'cancelled_by'  => $request->user()->id,
                    'cancelled_at'  => now(),
                    'cancel_reason' => $data['reason'] ?? null,
                ]);

                AuditTrail::record($request, 'leave', $new === LeaveDetail::STATUS_CANCELLED ? 'cancelled' : 'cancellation_requested',
                    $leave, ['leave_status' => $old], ['leave_status' => $new], $data['reason'] ?? null);

                return $new;
            });

            if ($result === null) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'This request can no longer be cancelled.',
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => $result === LeaveDetail::STATUS_CANCELLED
                    ? 'Your leave request has been cancelled.'
                    : 'Your cancellation request was sent to HR.',
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'Only your own pending or approved requests can be cancelled.',
            ], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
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