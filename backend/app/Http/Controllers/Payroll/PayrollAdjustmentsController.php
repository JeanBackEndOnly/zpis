<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\StoreAdjustmentRequest;
use App\Http\Requests\Payroll\UpdateAdjustmentRequest;
use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AdjustmentService;
use App\Support\Payroll\PersonName;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Adjustments (step P4, Payroll role): one-time earnings, commissions, corrections, back pay.
 *
 *   GET  /payroll/adjustments                         list (?period_id=&status=&kind=&search=&page=) and the form options
 *   POST /payroll/adjustments                         add (reason required)
 *   PUT  /payroll/adjustments/{adjustment}            change amount and reason (period still editable)
 *   POST /payroll/adjustments/{adjustment}/cancel     cancel (reason required)
 *   POST /payroll/adjustments/{adjustment}/reverse    add a negative row to an open period (period no longer editable)
 */
class PayrollAdjustmentsController extends Controller
{
    public function __construct(private readonly AdjustmentService $adjustments)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollAdjustment::class) !== true) {
                return $this->forbidden();
            }

            $search = trim((string) $request->input('search', ''));

            $page = PayrollAdjustment::query()
                ->with(['employee.user:id,first_name,middle_name,last_name,suffix', 'period', 'earningType', 'deductionType', 'creator'])
                ->when($request->filled('period_id'), fn ($q) => $q->where('payroll_period_id', $request->integer('period_id')))
                ->when(
                    in_array($request->input('status'), PayrollAdjustment::STATUSES, true),
                    fn ($q) => $q->where('status', $request->input('status'))
                )
                ->when(
                    in_array($request->input('kind'), PayrollAdjustment::KINDS, true),
                    fn ($q) => $q->where('kind', $request->input('kind'))
                )
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

                    $q->whereHas('employee', function ($e) use ($like) {
                        $e->where('employment_id', 'like', $like)
                            ->orWhereHas('user', fn ($u) => $u->where('first_name', 'like', $like)
                                ->orWhere('middle_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like));
                    });
                })
                ->orderByDesc('id')
                ->paginate(min(max($request->integer('per_page', 15), 1), 100))
                ->through(fn (PayrollAdjustment $a) => $this->row($a));

            return response()->json([
                'status'  => 1,
                'message' => 'Adjustments retrieved successfully.',
                'data'    => ['adjustments' => $page, 'options' => $this->options()],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(StoreAdjustmentRequest $request): JsonResponse
    {
        try {
            $adjustment = $this->adjustments->add($request, $request->validated());

            return response()->json([
                'status'  => 1,
                'message' => 'The adjustment was added.',
                'data'    => $this->row($this->loaded($adjustment)),
            ], 201);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdateAdjustmentRequest $request, PayrollAdjustment $adjustment): JsonResponse
    {
        try {
            $adjustment = $this->adjustments->update($request, $adjustment, $request->validated());

            return response()->json([
                'status'  => 1,
                'message' => 'The adjustment was updated.',
                'data'    => $this->row($this->loaded($adjustment)),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function cancel(Request $request, PayrollAdjustment $adjustment): JsonResponse
    {
        try {
            if ($request->user()?->can('cancel', $adjustment) !== true) {
                return $this->forbidden();
            }

            $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [
                'reason.required' => 'A reason is required to cancel an adjustment.',
            ]);

            $adjustment = $this->adjustments->cancel($request, $adjustment, $data['reason']);

            return response()->json([
                'status'  => 1,
                'message' => 'The adjustment was cancelled.',
                'data'    => $this->row($this->loaded($adjustment)),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function reverse(Request $request, PayrollAdjustment $adjustment): JsonResponse
    {
        try {
            if ($request->user()?->can('reverse', $adjustment) !== true) {
                return $this->forbidden();
            }

            $data = $request->validate([
                'payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
                'reason'            => ['required', 'string', 'max:255'],
            ], [
                'payroll_period_id.required' => 'Please choose the period that takes the reversal.',
                'reason.required'            => 'A reason is required to reverse an adjustment.',
            ]);

            $reversal = $this->adjustments->reverse(
                $request,
                $adjustment->loadMissing('period'),
                PayrollPeriod::findOrFail($data['payroll_period_id']),
                $data['reason']
            );

            return response()->json([
                'status'  => 1,
                'message' => 'The adjustment was reversed in the chosen period.',
                'data'    => $this->row($this->loaded($reversal)),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    private function loaded(PayrollAdjustment $adjustment): PayrollAdjustment
    {
        return $adjustment->load(['employee.user:id,first_name,middle_name,last_name,suffix', 'period', 'earningType', 'deductionType', 'creator']);
    }

    /** @return array<string, mixed> */
    private function row(PayrollAdjustment $a): array
    {
        $active   = $a->status === PayrollAdjustment::STATUS_ACTIVE && ! $a->isReversal();
        $editable = AdjustmentService::periodIsEditable($a->period);

        return [
            'id'            => $a->id,
            'employee_id'   => $a->employee_id,
            'employment_id' => $a->employee?->employment_id,
            'full_name'     => PersonName::employee($a->employee),
            'period'        => [
                'id'     => $a->period->id,
                'start'  => $a->period->period_start->toDateString(),
                'end'    => $a->period->period_end->toDateString(),
                'status' => $a->period->status,
            ],
            'kind'          => $a->kind,
            'type_name'     => $a->kind === PayrollAdjustment::KIND_EARNING ? $a->earningType?->name : $a->deductionType?->name,
            'amount'        => number_format((float) $a->amount, 2, '.', ''),
            'reason'        => $a->reason,
            'status'        => $a->status,
            'is_reversal'   => $a->isReversal(),
            'created_by'    => $a->creator ? PersonName::user($a->creator) : null,
            'created_at'    => $a->created_at?->toIso8601String(),
            'can_edit'      => $active && $editable,
            'can_cancel'    => $active && $editable,
            'can_reverse'   => $active && ! $editable,
        ];
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        $today = Carbon::today()->toDateString();

        return [
            'periods' => PayrollPeriod::query()->orderByDesc('period_start')->limit(48)->get()
                ->map(fn (PayrollPeriod $p) => [
                    'id'       => $p->id,
                    'start'    => $p->period_start->toDateString(),
                    'end'      => $p->period_end->toDateString(),
                    'status'   => $p->status,
                    'editable' => AdjustmentService::periodIsEditable($p),
                ])->values(),
            'earning_types' => EarningType::query()->effectiveOn($today)->orderBy('name')->get(['id', 'name', 'taxable', 'recurring']),
            'deduction_types' => DeductionType::query()->effectiveOn($today)->orderBy('priority')->get(['id', 'name']),
            'kinds' => PayrollAdjustment::KINDS,
        ];
    }

    private function rejected(DomainException $e): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => $e->getMessage()], 422);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => 'You are not authorized to perform this action.'], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json(['status' => 0, 'message' => 'server error'], 500);
    }
}