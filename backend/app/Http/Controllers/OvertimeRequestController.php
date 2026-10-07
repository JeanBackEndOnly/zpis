<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\OvertimeDetailsRequest;
use App\Models\OvertimeDetail;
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
 * Employee self-service: the logged-in employee files and follows
 * their own overtime requests ("Request overtime" form).
 */
class OvertimeRequestController extends Controller
{
    use AuthorizesRequests;

    /**
     * GET /overtime-requests?overtime_status=&page=
     * The logged-in employee's own requests, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'overtime_status' => ['nullable', Rule::in(OvertimeDetail::STATUSES)],
            ]);

            $requests = OvertimeDetail::query()
                ->whereHas('employee_information', function ($query) use ($request) {
                    $query->where('user_id', $request->user()->id);
                })
                ->when($request->filled('overtime_status'), function ($query) use ($request) {
                    $query->where('overtime_status', $request->overtime_status);
                })
                ->orderByDesc('overtime_date')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Overtime requests retrieved successfully.',
                'data'    => $requests,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /overtime-requests
     */
    public function store(OvertimeDetailsRequest $request): JsonResponse
    {
        try {
            $employee = $request->user()->employee_information;

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your employment details have not been set up yet. Please contact HR.',
                ], 422);
            }

            $this->authorize('create', OvertimeDetail::class);

            $data = $request->validated();

            $overtime = DB::transaction(function () use ($request, $employee, $data) {
                // One pending / approved request per date (checked inside the transaction)
                $duplicate = OvertimeDetail::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('overtime_date', $data['overtime_date'])
                    ->whereIn('overtime_status', OvertimeDetail::ACTIVE_STATUSES)
                    ->lockForUpdate()
                    ->exists();

                if ($duplicate) {
                    return null;
                }

                $overtime = OvertimeDetail::create([
                    'employee_id'     => $employee->id,
                    'overtime_date'   => $data['overtime_date'],
                    'start_time'      => $data['start_time'],
                    'end_time'        => $data['end_time'],
                    'total_hours'     => OvertimeDetail::hoursBetween($data['start_time'], $data['end_time']), // never trusted from the client
                    'reason'          => $data['reason'],
                    'request_date'    => now()->toDateString(),
                    'overtime_status' => OvertimeDetail::STATUS_PENDING,
                ]);

                AuditTrail::record($request, 'overtime', 'requested', $overtime, null,
                    ['overtime_status' => OvertimeDetail::STATUS_PENDING, 'total_hours' => $overtime->total_hours]);

                return $overtime;
            });

            if ($overtime === null) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You already have a pending or approved overtime request on that date.',
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your overtime request has been submitted successfully.',
                'data'    => $overtime,
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /overtime-requests/{overtime_detail}
     */
    public function show(OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('view', $overtime_detail);

            return response()->json([
                'status'  => 1,
                'message' => 'Overtime request retrieved successfully.',
                'data'    => $overtime_detail,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /overtime-requests/{overtime_detail}/cancel
     * Cancel instead of delete. Only your own PENDING request: once HR approved it,
     * HR voids it (nothing is deleted).
     */
    public function cancel(Request $request, OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('cancel', $overtime_detail);

            $data = $request->validate([
                'reason' => ['nullable', 'string', 'max:255'],
            ]);

            $done = DB::transaction(function () use ($request, $overtime_detail, $data) {
                $overtime = OvertimeDetail::query()->lockForUpdate()->findOrFail($overtime_detail->id);

                if ($overtime->overtime_status !== OvertimeDetail::STATUS_PENDING) {
                    return false; // changed by someone else in the meantime
                }

                $overtime->update([
                    'overtime_status' => OvertimeDetail::STATUS_CANCELLED,
                    'cancelled_by'    => $request->user()->id,
                    'cancelled_at'    => now(),
                    'cancel_reason'   => $data['reason'] ?? null,
                ]);

                AuditTrail::record($request, 'overtime', 'cancelled', $overtime,
                    ['overtime_status' => OvertimeDetail::STATUS_PENDING],
                    ['overtime_status' => OvertimeDetail::STATUS_CANCELLED],
                    $data['reason'] ?? null);

                return true;
            });

            if (! $done) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'This request can no longer be cancelled.',
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Your overtime request has been cancelled.',
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'Only your own pending requests can be cancelled.',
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