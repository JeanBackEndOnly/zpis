<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\ClosePayrollPeriodRequest;
use App\Http\Requests\Payroll\GeneratePayrollYearRequest;
use App\Http\Requests\Payroll\OpenPayrollPeriodRequest;
use App\Http\Requests\Payroll\StorePayrollPeriodRequest;
use App\Http\Requests\Payroll\UpdatePayrollPeriodRequest;
use App\Models\AuditLog;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollPeriodService;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Payroll Periods (step P2, Payroll role).
 *
 *   GET  /payroll/payroll-periods                       list (?status=&year=&page=)
 *   POST /payroll/payroll-periods                       create one period
 *   POST /payroll/payroll-periods/generate              create every period of a year as Drafts
 *   GET  /payroll/payroll-periods/{payroll_period}      one period with its history
 *   PUT  /payroll/payroll-periods/{payroll_period}      change the dates (Draft or Open only)
 *   POST /payroll/payroll-periods/{payroll_period}/open   Draft -> Open
 *   POST /payroll/payroll-periods/{payroll_period}/close  Released -> Closed
 */
class PayrollPeriodsController extends Controller
{
    public function __construct(private readonly PayrollPeriodService $periods)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollPeriod::class) !== true) {
                return $this->forbidden();
            }

            $year = $request->filled('year') ? $request->integer('year') : null;

            $page = PayrollPeriod::query()
                ->when($year, fn ($q) => $q->whereYear('period_start', $year))
                ->when(
                    in_array($request->input('status'), PayrollPeriod::STATUSES, true),
                    fn ($q) => $q->where('status', $request->input('status'))
                )
                ->orderByDesc('period_start')
                ->paginate(min(max($request->integer('per_page', 15), 1), 100))
                ->through(fn (PayrollPeriod $p) => $this->row($p, $request));

            $thisYear = (int) Carbon::today()->format('Y');

            $years = PayrollPeriod::query()->get(['period_start'])
                ->map(fn (PayrollPeriod $p) => (int) $p->period_start->format('Y'))
                ->toBase()
                ->merge([$thisYear - 1, $thisYear, $thisYear + 1])
                ->unique()->sortDesc()->values();

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll periods retrieved successfully.',
                'data'    => [
                    'periods'  => $page,
                    'years'    => $years,
                    'statuses' => PayrollPeriod::STATUSES,
                    'types'    => $this->types(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll period retrieved successfully.',
                'data'    => $this->row($payrollPeriod, $request) + [
                    'history' => $this->history($payrollPeriod),
                    'types'   => $this->types(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function store(StorePayrollPeriodRequest $request): JsonResponse
    {
        try {
            $period = $this->periods->create($request, $request->validated());

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll period was created.',
                'data'    => $this->row($period, $request),
            ], 201);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function generate(GeneratePayrollYearRequest $request): JsonResponse
    {
        try {
            $result = $this->periods->generateYear(
                $request,
                $request->integer('year'),
                (string) $request->input('period_type'),
                $request->filled('pay_day_offset') ? $request->integer('pay_day_offset') : null,
            );

            $message = $result['created'] . ' period' . ($result['created'] === 1 ? '' : 's') . ' created';
            $message .= $result['skipped'] > 0 ? ', ' . $result['skipped'] . ' skipped (they overlap an existing period).' : '.';

            return response()->json(['status' => 1, 'message' => $message, 'data' => $result]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdatePayrollPeriodRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->periods->update($request, $payrollPeriod, $request->validated());

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll period was updated.',
                'data'    => $this->row($period, $request),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function open(OpenPayrollPeriodRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->periods->open($request, $payrollPeriod);

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll period is open.',
                'data'    => $this->row($period, $request),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function close(ClosePayrollPeriodRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->periods->close($request, $payrollPeriod);

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll period is closed.',
                'data'    => $this->row($period, $request),
            ]);
        } catch (DomainException $e) {
            return $this->rejected($e);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** @return array<string, mixed> */
    private function row(PayrollPeriod $p, Request $request): array
    {
        $user = $request->user();

        return [
            'id'                   => $p->id,
            'period_type'          => $p->period_type,
            'period_start'         => $p->period_start->toDateString(),
            'period_end'           => $p->period_end->toDateString(),
            'pay_date'             => $p->pay_date->toDateString(),
            'status'               => $p->status,
            'total_employees'      => $p->total_employees,
            'total_gross'          => $p->total_gross,
            'total_deductions'     => $p->total_deductions,
            'total_net'            => $p->total_net,
            'total_employer_share' => $p->total_employer_share,
            'is_locked'            => $p->isLocked(),
            // What the signed-in person can do with it right now (the screen shows only these buttons)
            'can_edit'             => $user?->can('update', $p) === true,
            'can_open'             => $user?->can('open', $p) === true && $p->canTransitionTo(PayrollPeriod::STATUS_OPEN),
            'can_close'            => $user?->can('close', $p) === true && $p->status === PayrollPeriod::STATUS_RELEASED,
        ];
    }

    /** What happened to the period, newest first. */
    private function history(PayrollPeriod $period): array
    {
        return AuditLog::query()
            ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')])
            ->where('module', PayrollAudit::MODULE)
            ->where('auditable_type', PayrollPeriod::class)
            ->where('auditable_id', $period->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id'         => $log->id,
                'action'     => $log->action,
                'actor'      => $log->user
                    ? implode(' ', array_filter([$log->user->first_name, $log->user->middle_name, $log->user->last_name, $log->user->suffix]))
                    : 'Unknown user',
                'reason'     => $log->reason,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function types(): array
    {
        return [
            ['value' => PayrollPeriod::TYPE_SEMI_MONTHLY, 'label' => 'Semi-monthly'],
            ['value' => PayrollPeriod::TYPE_MONTHLY, 'label' => 'Monthly'],
            ['value' => PayrollPeriod::TYPE_WEEKLY, 'label' => 'Weekly'],
        ];
    }

    private function rejected(DomainException $e): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => $e->getMessage()], 422);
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

        return response()->json(['status' => 0, 'message' => 'server error'], 500);
    }
}