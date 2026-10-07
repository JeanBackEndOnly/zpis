<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OvertimeDetail;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin / HR side of overtime requests.
 *  - Admin: view all overtime (read only). Admin files / cancels their own overtime through
 *    OvertimeRequestController, like any other employee.
 *  - HR: approve, disapprove, void (with remark). Nobody can review their own request.
 * Nothing is ever hard deleted: overtime is cancelled / voided.
 */
class OvertimeDetailsController extends Controller
{
    use AuthorizesRequests;

    private const RELATIONS = [
        'employee_information:id,user_id,department_id,unit_section_id,employment_id',
        'employee_information.user:id,first_name,middle_name,last_name,suffix,email',
        'employee_information.department:id,department_name',
        'employee_information.unit_section:id,unit_section_name',
        'reviewer:id,first_name,last_name',
        'canceller:id,first_name,last_name',
    ];

    /**
     * GET /admin/overtime-details
     *     ?overtime_status=&department_id=&unit_section_id=&search=&page=
     *     &date_from=YYYY-MM-DD&date_to=YYYY-MM-DD   (overtime date within the range)
     *
     * Pending requests are listed first, then the newest.
     * "counts" is the number of requests per status (for the filter tabs).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', OvertimeDetail::class);

            $validator = Validator::make($request->all(), [
                'overtime_status' => ['nullable', Rule::in(OvertimeDetail::STATUSES)],
                'date_from'       => ['nullable', 'date_format:Y-m-d', 'required_with:date_to'],
                'date_to'         => ['nullable', 'date_format:Y-m-d', 'required_with:date_from', 'after_or_equal:date_from'],
            ], [
                'date_to.after_or_equal'  => 'The end date must be on or after the start date.',
                'date_from.required_with' => 'Please provide both a start date and an end date.',
                'date_to.required_with'   => 'Please provide both a start date and an end date.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator);
            }

            $overtimes = OvertimeDetail::query()
                ->with(self::RELATIONS)
                ->when($request->filled('overtime_status'), function ($query) use ($request) {
                    $query->where('overtime_status', $request->overtime_status);
                })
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
                    $query->whereBetween('overtime_date', [$request->date_from, $request->date_to]);
                })
                ->orderByRaw("CASE WHEN overtime_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('overtime_date')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            $overtimes->getCollection()->each(fn (OvertimeDetail $overtime) => $this->flagOwn($overtime));

            $counts = OvertimeDetail::query()
                ->select('overtime_status', DB::raw('count(*) as total'))
                ->groupBy('overtime_status')
                ->pluck('total', 'overtime_status');

            return response()->json([
                'status'  => 1,
                'message' => 'Overtime requests retrieved successfully.',
                'data'    => $overtimes,
                'counts'  => collect(OvertimeDetail::STATUSES)
                    ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)])
                    ->all(),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/overtime-details/{overtime_detail}
     */
    public function show(OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('view', $overtime_detail);

            return response()->json([
                'status'  => 1,
                'message' => 'Overtime request retrieved successfully.',
                'data'    => $this->flagOwn($overtime_detail->load(self::RELATIONS)),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/overtime-details/{overtime_detail}/approve   (HR only, not your own request)
     * Only pending requests.
     */
    public function approve(Request $request, OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('approve', $overtime_detail);

            $changed = DB::transaction(function () use ($request, $overtime_detail) {
                $overtime = OvertimeDetail::query()->lockForUpdate()->findOrFail($overtime_detail->id);

                if ($overtime->overtime_status !== OvertimeDetail::STATUS_PENDING) {
                    return false;
                }

                $overtime->update([
                    'overtime_status' => OvertimeDetail::STATUS_APPROVED,
                    'reviewed_by'     => $request->user()->id,
                    'reviewed_at'     => now(),
                    'review_remark'   => null,
                ]);

                AuditTrail::record($request, 'overtime', 'approved', $overtime,
                    ['overtime_status' => OvertimeDetail::STATUS_PENDING],
                    ['overtime_status' => OvertimeDetail::STATUS_APPROVED]);

                return true;
            });

            if (! $changed) {
                return $this->unprocessable('Only pending requests can be approved.');
            }

            return response()->json([
                'status'  => 1,
                'message' => $this->ownerName($overtime_detail) . '\'s overtime request has been approved.',
                'data'    => $this->flagOwn($overtime_detail->fresh(self::RELATIONS)),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/overtime-details/{overtime_detail}/disapprove   (HR only, not your own request)
     * Only pending requests. A remark is required.
     */
    public function disapprove(Request $request, OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('disapprove', $overtime_detail);

            $data = $request->validate(['remark' => ['required', 'string', 'max:255']]);

            $changed = DB::transaction(function () use ($request, $overtime_detail, $data) {
                $overtime = OvertimeDetail::query()->lockForUpdate()->findOrFail($overtime_detail->id);

                if ($overtime->overtime_status !== OvertimeDetail::STATUS_PENDING) {
                    return false;
                }

                $overtime->update([
                    'overtime_status' => OvertimeDetail::STATUS_DISAPPROVED,
                    'reviewed_by'     => $request->user()->id,
                    'reviewed_at'     => now(),
                    'review_remark'   => $data['remark'],
                ]);

                AuditTrail::record($request, 'overtime', 'disapproved', $overtime,
                    ['overtime_status' => OvertimeDetail::STATUS_PENDING],
                    ['overtime_status' => OvertimeDetail::STATUS_DISAPPROVED],
                    $data['remark']);

                return true;
            });

            if (! $changed) {
                return $this->unprocessable('Only pending requests can be disapproved.');
            }

            return response()->json([
                'status'  => 1,
                'message' => $this->ownerName($overtime_detail) . '\'s overtime request has been disapproved.',
                'data'    => $this->flagOwn($overtime_detail->fresh(self::RELATIONS)),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/overtime-details/{overtime_detail}/void   (HR only, not your own request)
     * Cancel / void instead of delete. Works on pending and approved overtime. A remark is required.
     */
    public function void(Request $request, OvertimeDetail $overtime_detail): JsonResponse
    {
        try {
            $this->authorize('void', $overtime_detail);

            $data = $request->validate(['remark' => ['required', 'string', 'max:255']]);

            $error = DB::transaction(function () use ($request, $overtime_detail, $data) {
                $overtime = OvertimeDetail::query()->lockForUpdate()->findOrFail($overtime_detail->id);

                if (! in_array($overtime->overtime_status, OvertimeDetail::ACTIVE_STATUSES, true)) {
                    return 'Only pending or approved overtime can be voided.';
                }

                $old = $overtime->overtime_status;

                $overtime->update([
                    'overtime_status' => OvertimeDetail::STATUS_CANCELLED,
                    'cancelled_by'    => $request->user()->id,
                    'cancelled_at'    => now(),
                    'cancel_reason'   => $data['remark'],
                ]);

                AuditTrail::record($request, 'overtime', 'voided', $overtime,
                    ['overtime_status' => $old],
                    ['overtime_status' => OvertimeDetail::STATUS_CANCELLED],
                    $data['remark']);

                return null;
            });

            if ($error) {
                return $this->unprocessable($error);
            }

            return response()->json([
                'status'  => 1,
                'message' => $this->ownerName($overtime_detail) . '\'s overtime request has been voided.',
                'data'    => $this->flagOwn($overtime_detail->fresh(self::RELATIONS)),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Tell the frontend which rows belong to the logged-in user (they may cancel those).
     */
    private function flagOwn(OvertimeDetail $overtime): OvertimeDetail
    {
        $overtime->setAttribute(
            'is_own',
            (int) $overtime->employee_information?->user_id === (int) auth()->id()
        );

        return $overtime;
    }

    private function ownerName(OvertimeDetail $overtime): string
    {
        $overtime->loadMissing('employee_information.user');
        $user = $overtime->employee_information?->user;

        if (! $user) {
            return 'The employee';
        }

        return implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
            $user->suffix,
        ]));
    }

    private function invalid(ValidatorContract $validator): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $validator->errors()->first(),
            'errors'  => $validator->errors(),
        ], 422);
    }

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => $message,
        ], 422);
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