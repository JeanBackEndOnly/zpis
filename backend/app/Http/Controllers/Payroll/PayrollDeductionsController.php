<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\StoreDeductionRequest;
use App\Http\Requests\Payroll\UpdateDeductionRequest;
use App\Models\Deduction;
use App\Models\DeductionType;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AdjustmentService;
use App\Services\Payroll\DeductionService;
use App\Support\Payroll\PersonName;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Deductions and loans (step P4, Payroll role).
 *
 *   GET  /payroll/deductions                      list (?status=&search=&page=) and the form options
 *   POST /payroll/deductions                      add
 *   GET  /payroll/deductions/{deduction}          one deduction with its ledger and the installments still to come
 *   PUT  /payroll/deductions/{deduction}          change the installment amount or the reference number
 *   POST /payroll/deductions/{deduction}/pause    pause
 *   POST /payroll/deductions/{deduction}/resume   resume
 *   POST /payroll/deductions/{deduction}/cancel   cancel (reason required)
 */
class PayrollDeductionsController extends Controller
{
    public function __construct(private readonly DeductionService $deductions)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', Deduction::class) !== true) {
                return $this->forbidden();
            }

            $search = trim((string) $request->input('search', ''));

            $page = Deduction::query()
                ->with(['employee.user:id,first_name,middle_name,last_name,suffix', 'deduction_type', 'startPeriod'])
                ->when(
                    in_array($request->input('status'), Deduction::STATUSES, true),
                    fn ($q) => $q->where('status', $request->input('status'))
                )
                ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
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
                ->through(fn (Deduction $d) => $this->row($d));

            return response()->json([
                'status'  => 1,
                'message' => 'Deductions retrieved successfully.',
                'data'    => ['deductions' => $page, 'options' => $this->options(), 'statuses' => Deduction::STATUSES],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Request $request, Deduction $deduction): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $deduction) !== true) {
                return $this->forbidden();
            }

            $deduction->load(['employee.user:id,first_name,middle_name,last_name,suffix', 'deduction_type', 'startPeriod', 'payments.period']);

            return response()->json([
                'status'  => 1,
                'message' => 'Deduction retrieved successfully.',
                'data'    => $this->row($deduction) + [
                    'ledger' => $deduction->payments->map(fn ($p) => [
                        'id'            => $p->id,
                        'period_start'  => $p->period->period_start->toDateString(),
                        'period_end'    => $p->period->period_end->toDateString(),
                        'amount'        => number_format((float) $p->amount, 2, '.', ''),
                        'balance_after' => number_format((float) $p->balance_after, 2, '.', ''),
                        'reversed'      => $p->reversed,
                    ])->values(),
                    'schedule' => $deduction->hasBalance() && $deduction->status !== Deduction::STATUS_CANCELLED
                        ? DeductionService::schedule((string) $deduction->remaining_balance, (string) $deduction->monthly_amortization)
                        : [],
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(StoreDeductionRequest $request): JsonResponse
    {
        try {
            $deduction = $this->deductions->create($request, $request->validated());

            return response()->json([
                'status'  => 1,
                'message' => 'The deduction was added.',
                'data'    => $this->row($deduction->load(['employee.user:id,first_name,middle_name,last_name,suffix', 'deduction_type', 'startPeriod'])),
            ], 201);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdateDeductionRequest $request, Deduction $deduction): JsonResponse
    {
        return $this->act(fn () => $this->deductions->update($request, $deduction, $request->validated()), 'The deduction was updated.');
    }

    public function pause(Request $request, Deduction $deduction): JsonResponse
    {
        if ($request->user()?->can('pause', $deduction) !== true) {
            return $this->forbidden();
        }

        return $this->act(fn () => $this->deductions->pause($request, $deduction), 'The deduction is paused. Nothing is taken until it is resumed.');
    }

    public function resume(Request $request, Deduction $deduction): JsonResponse
    {
        if ($request->user()?->can('pause', $deduction) !== true) {
            return $this->forbidden();
        }

        return $this->act(fn () => $this->deductions->resume($request, $deduction), 'The deduction is active again.');
    }

    public function cancel(Request $request, Deduction $deduction): JsonResponse
    {
        if ($request->user()?->can('cancel', $deduction) !== true) {
            return $this->forbidden();
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [
            'reason.required' => 'A reason is required to cancel a deduction.',
        ]);

        return $this->act(fn () => $this->deductions->cancel($request, $deduction, $data['reason']), 'The deduction was cancelled.');
    }

    private function act(callable $change, string $message): JsonResponse
    {
        try {
            /** @var Deduction $deduction */
            $deduction = $change();

            return response()->json([
                'status'  => 1,
                'message' => $message,
                'data'    => $this->row($deduction->load(['employee.user:id,first_name,middle_name,last_name,suffix', 'deduction_type', 'startPeriod'])),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** @return array<string, mixed> */
    private function row(Deduction $d): array
    {
        $hasBalance = $d->hasBalance();
        $open       = in_array($d->status, [Deduction::STATUS_ACTIVE, Deduction::STATUS_PAUSED], true);

        return [
            'id'                   => $d->id,
            'employee_id'          => $d->employee_id,
            'employment_id'        => $d->employee?->employment_id,
            'full_name'            => PersonName::employee($d->employee),
            'type_name'            => $d->deduction_type?->name,
            'is_loan'              => (bool) $d->deduction_type?->is_loan,
            'has_balance'          => $hasBalance,
            'total_amount'         => $d->total_amount !== null ? number_format((float) $d->total_amount, 2, '.', '') : null,
            'installments'         => $d->installments,
            'installment_amount'   => number_format((float) $d->monthly_amortization, 2, '.', ''),
            'next_installment'     => DeductionService::nextInstallment((string) $d->monthly_amortization, (string) $d->remaining_balance, $hasBalance),
            'remaining_balance'    => number_format((float) $d->remaining_balance, 2, '.', ''),
            'status'               => $d->status,
            'reference_no'         => $d->reference_no,
            'start_period'         => $d->startPeriod
                ? ['id' => $d->startPeriod->id, 'start' => $d->startPeriod->period_start->toDateString(), 'end' => $d->startPeriod->period_end->toDateString()]
                : null,
            'cancel_reason'        => $d->cancel_reason,
            'can_edit'             => $open,
            'can_pause'            => $d->status === Deduction::STATUS_ACTIVE,
            'can_resume'           => $d->status === Deduction::STATUS_PAUSED,
            'can_cancel'           => $open,
        ];
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'types' => DeductionType::query()->effectiveOn(Carbon::today()->toDateString())->orderBy('priority')
                ->get(['id', 'name', 'priority', 'is_loan', 'has_balance']),
            'periods' => PayrollPeriod::query()
                ->whereIn('status', AdjustmentService::EDITABLE_PERIOD_STATUSES)
                ->orderBy('period_start')->limit(36)->get()
                ->map(fn (PayrollPeriod $p) => [
                    'id' => $p->id, 'start' => $p->period_start->toDateString(), 'end' => $p->period_end->toDateString(), 'status' => $p->status,
                ])->values(),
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