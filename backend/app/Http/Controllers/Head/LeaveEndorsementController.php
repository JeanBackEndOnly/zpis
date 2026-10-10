<?php

namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LeaveDetail;
use App\Models\UnitSection;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Head > Leave Management > Endorse Leave (optional in the Role-Permission Matrix).
 *  - A Head sees leave requests of employees in the department / unit they head
 *    (departments.head_employee_id / unit_section.head_employee_id). Never their own request.
 *  - Endorse is a recommendation only. It does not approve anything and does not change
 *    leave_status. HR still approves or disapproves (LeaveDetailPolicy).
 *  - Only pending requests can be endorsed, once.
 */
class LeaveEndorsementController extends Controller
{
    use AuthorizesRequests;

    private const RELATIONS = [
        'leave_dates:id,leave_id,leave_date',
        'employee_information:id,user_id,department_id,unit_section_id,employment_id',
        'employee_information.user:id,first_name,middle_name,last_name,suffix,email',
        'employee_information.department:id,department_name',
        'employee_information.unit_section:id,unit_section_name',
        'reviewer:id,first_name,last_name',
    ];

    /**
     * GET /head/leave-endorsements?endorsement=to_endorse|endorsed|all&search=&page=
     *
     * to_endorse = pending and not endorsed yet (oldest first, so the longest waiting is first)
     * endorsed   = already endorsed by a Head (newest first)
     * all        = every request in the Head's department / unit (newest first)
     * "counts" is for the filter tabs.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'endorsement' => ['nullable', Rule::in(['to_endorse', 'endorsed', 'all'])],
                'search'      => ['nullable', 'string', 'max:100'],
            ]);

            $filter = $data['endorsement'] ?? 'to_endorse';

            $query = $this->scopedQuery($request)
                ->when($request->filled('search'), function (Builder $query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->whereHas('employee_information', function ($e) use ($search) {
                        $e->where('employment_id', 'like', $search)
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->where('first_name', 'like', $search)
                                    ->orWhere('middle_name', 'like', $search)
                                    ->orWhere('last_name', 'like', $search);
                            });
                    });
                });

            if ($filter === 'to_endorse') {
                $query->where('leave_status', LeaveDetail::STATUS_PENDING)
                    ->whereNull('endorsed_by')
                    ->orderBy('request_date')
                    ->orderBy('id');
            } elseif ($filter === 'endorsed') {
                $query->whereNotNull('endorsed_by')
                    ->orderByDesc('endorsed_at')
                    ->orderByDesc('id');
            } else {
                $query->orderByDesc('request_date')->orderByDesc('id');
            }

            $leaves = $query->paginate($request->integer('per_page', 10));

            $leaves->getCollection()->each(fn (LeaveDetail $leave) => $this->flag($request, $leave));

            return response()->json([
                'status'  => 1,
                'message' => 'Leave requests retrieved successfully.',
                'data'    => $leaves,
                'counts'  => [
                    'to_endorse' => (clone $this->scopedQuery($request))
                        ->where('leave_status', LeaveDetail::STATUS_PENDING)
                        ->whereNull('endorsed_by')
                        ->count(),
                    'endorsed'   => (clone $this->scopedQuery($request))
                        ->whereNotNull('endorsed_by')
                        ->count(),
                    'all'        => (clone $this->scopedQuery($request))->count(),
                ],
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /head/leave-endorsements/{leave_detail}
     */
    public function show(Request $request, LeaveDetail $leave_detail): JsonResponse
    {
        try {
            $this->authorize('viewForEndorsement', $leave_detail);

            return response()->json([
                'status'  => 1,
                'message' => 'Leave request retrieved successfully.',
                'data'    => $this->flag($request, $leave_detail->load(self::RELATIONS)),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /head/leave-endorsements/{leave_detail}/endorse
     * Optional remark. Pending requests only, once. leave_status stays "pending" (HR decides).
     */
    public function endorse(Request $request, LeaveDetail $leave_detail): JsonResponse
    {
        try {
            $this->authorize('viewForEndorsement', $leave_detail);

            $data = $request->validate([
                'remark' => ['nullable', 'string', 'max:255'],
            ]);

            $error = DB::transaction(function () use ($request, $leave_detail, $data) {
                // Lock the row so two endorsements cannot happen at the same time
                $leave = LeaveDetail::query()->lockForUpdate()->findOrFail($leave_detail->id);

                if ($leave->leave_status !== LeaveDetail::STATUS_PENDING) {
                    return 'Only pending requests can be endorsed.';
                }

                if ($leave->endorsed_by !== null) {
                    return 'This request has already been endorsed.';
                }

                $remark = isset($data['remark']) && trim($data['remark']) !== '' ? trim($data['remark']) : null;

                $leave->update([
                    'endorsed_by'    => $request->user()->id,
                    'endorsed_at'    => now(),
                    'endorse_remark' => $remark,
                ]);

                AuditTrail::record($request, 'leave', 'endorsed', $leave,
                    ['endorsed_by' => null],
                    ['endorsed_by' => $request->user()->id],
                    $remark);

                return null;
            });

            if ($error) {
                return response()->json([
                    'status'  => 0,
                    'message' => $error,
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => $this->ownerName($leave_detail) . '\'s leave request has been endorsed to HR.',
                'data'    => $this->flag($request, $leave_detail->fresh(self::RELATIONS)),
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
     * Leave requests of employees in the department(s) / unit(s) this Head heads,
     * never the Head's own requests.
     */
    private function scopedQuery(Request $request): Builder
    {
        $user = $request->user();
        $headId = $user->employee_information()->value('id');

        $query = LeaveDetail::query()->with(self::RELATIONS);

        // No employment details means no head assignment: nothing to show
        // (a null id must never reach where(), it would turn into "IS NULL")
        if (! $headId) {
            return $query->whereRaw('0 = 1');
        }

        $departmentIds = Department::query()->where('head_employee_id', $headId)->pluck('id');
        $unitIds = UnitSection::query()->where('head_employee_id', $headId)->pluck('id');

        return $query->whereHas('employee_information', function ($e) use ($user, $departmentIds, $unitIds) {
            $e->where('user_id', '!=', $user->id)
                ->where(function ($scope) use ($departmentIds, $unitIds) {
                    $scope->whereIn('department_id', $departmentIds)
                        ->orWhereIn('unit_section_id', $unitIds);
                });
        });
    }

    /**
     * Tell the frontend whether this Head can endorse the row right now.
     */
    private function flag(Request $request, LeaveDetail $leave): LeaveDetail
    {
        $leave->setAttribute('can_endorse', $request->user()->can('endorse', $leave));

        return $leave;
    }

    private function ownerName(LeaveDetail $leave): string
    {
        $leave->loadMissing('employee_information.user');
        $user = $leave->employee_information?->user;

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

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You can only endorse leave requests from the department or unit you head.',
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