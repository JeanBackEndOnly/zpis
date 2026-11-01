<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AttendanceProcessor;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Attendance, leave and overtime processing (step P3, Payroll role).
 *
 *   GET  /payroll/payroll-periods/{payroll_period}/attendance             the summary of every employee
 *   GET  /payroll/payroll-periods/{payroll_period}/attendance/readiness   what is still unresolved
 *   POST /payroll/payroll-periods/{payroll_period}/attendance/process     (re)build the summaries
 */
class AttendanceSummariesController extends Controller
{
    public function __construct(private readonly AttendanceProcessor $processor)
    {
    }

    public function index(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            $summaries = PayrollAttendanceSummary::query()
                ->where('payroll_period_id', $payrollPeriod->id)
                ->with(['employee' => fn ($q) => $q->withTrashed()
                    ->select('id', 'user_id', 'employment_id')
                    ->with('user:id,first_name,middle_name,last_name,suffix')])
                ->get()
                ->map(fn (PayrollAttendanceSummary $s) => $this->row($s))
                ->sortBy('full_name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            return response()->json([
                'status'  => 1,
                'message' => 'Attendance summaries retrieved successfully.',
                'data'    => [
                    'period' => [
                        'id'           => $payrollPeriod->id,
                        'period_start' => $payrollPeriod->period_start->toDateString(),
                        'period_end'   => $payrollPeriod->period_end->toDateString(),
                        'status'       => $payrollPeriod->status,
                        'can_process'  => $payrollPeriod->isComputable()
                            && $request->user()?->can('compute', $payrollPeriod) === true,
                    ],
                    'summaries'   => $summaries,
                    'computed_at' => $summaries->pluck('computed_at')->filter()->max(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function readiness(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Readiness check done.',
                'data'    => $this->processor->readiness($payrollPeriod),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function process(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('compute', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            $result = $this->processor->process($request, $payrollPeriod);

            return response()->json([
                'status'  => 1,
                'message' => 'Attendance processed for ' . $result['processed'] . ' employee' . ($result['processed'] === 1 ? '' : 's') . '.',
                'data'    => $result,
            ]);
        } catch (DomainException $e) {
            return response()->json(['status' => 0, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** @return array<string, mixed> */
    private function row(PayrollAttendanceSummary $s): array
    {
        $user = $s->employee?->user;

        return [
            'employee_id'   => $s->employee_id,
            'employment_id' => $s->employee?->employment_id,
            'full_name'     => $user
                ? implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name, $user->suffix]))
                : 'Unknown employee',
            'computed_at'   => $s->computed_at?->toIso8601String(),
        ] + $s->only(PayrollAttendanceSummary::NUMBERS);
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