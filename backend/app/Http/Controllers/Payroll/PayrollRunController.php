<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\ComputePayrollRequest;
use App\Http\Requests\Payroll\HoldPayrollDetailRequest;
use App\Http\Requests\Payroll\SubmitPayrollRequest;
use App\Jobs\ComputePayrollRunJob;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Services\Payroll\AttendanceProcessor;
use App\Services\Payroll\PayrollNotifier;
use App\Services\Payroll\PayrollRunProgress;
use App\Services\Payroll\PayrollRunService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Payroll Run workspace (step P6, Payroll role).
 *
 *   GET  /payroll/payroll-runs                                      run history
 *   GET  /payroll/payroll-periods/{payroll_period}/run              totals, employees with flags, not computed, comparison
 *   GET  /payroll/payroll-periods/{payroll_period}/run/readiness    what still blocks the run
 *   GET  /payroll/payroll-periods/{payroll_period}/run/progress     progress of the background computation
 *   POST /payroll/payroll-periods/{payroll_period}/compute          compute or recompute (all, or employee_ids)
 *   PUT  /payroll/payroll-periods/{payroll_period}/submit           send to Admin for approval
 *   GET  /payroll/details/{payroll_detail}                          per-employee breakdown
 *   PUT  /payroll/details/{payroll_detail}/hold                     hold or release the hold of an employee
 *
 * Step X1: the readiness check alerts Payroll when it finds blocking problems, and a submitted run alerts Admin.
 */
class PayrollRunController extends Controller
{
    public function __construct(
        private readonly PayrollRunService $run,
        private readonly AttendanceProcessor $attendance,
        private readonly PayrollNotifier $notifier,
    ) {
    }

    public function history(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollPeriod::class) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll runs retrieved successfully.',
                'data'    => $this->run->history($request->integer('page', 1), $request->integer('per_page', 20)),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function overview(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll run retrieved successfully.',
                'data'    => $this->run->overview($payrollPeriod, $request->only([
                    'department_id', 'unit_section_id', 'employee', 'employee_id',
                    'status', 'flagged', 'page', 'per_page',
                ]), $request->user()),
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

            $readiness = $this->attendance->readiness($payrollPeriod);

            // X1: Payroll is told (once) when the check finds problems that block the run
            if ($payrollPeriod->isComputable()) {
                $this->safely(fn () => $this->notifier->readinessIssues($payrollPeriod, $readiness));
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Readiness check done.',
                'data'    => $readiness,
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function progress(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Progress retrieved successfully.',
                'data'    => PayrollRunProgress::get($payrollPeriod->id),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function compute(ComputePayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if (! $payrollPeriod->isComputable()) {
                return $this->unprocessable('Only an Open or Computed period can be computed. This one is ' . $payrollPeriod->status . '.');
            }

            if (PayrollRunProgress::isActive($payrollPeriod->id)) {
                return $this->unprocessable('A computation is already running for this period. Please wait for it to finish.');
            }

            $everyone = $this->attendance->employees($payrollPeriod)->pluck('id')->all();
            $chosen   = $request->validated('employee_ids');
            $ids      = $chosen ? array_values(array_intersect($everyone, $chosen)) : $everyone;

            if ($ids === []) {
                return $this->unprocessable('There are no employees to compute in this period.');
            }

            $recompute = $payrollPeriod->details()->exists();
            $userId    = $request->user()?->id;

            PayrollRunProgress::queued($payrollPeriod->id, count($ids), $userId, $recompute);

            try {
                ComputePayrollRunJob::dispatch($payrollPeriod->id, $ids, $userId, $recompute);
            } catch (\Throwable $e) {
                PayrollRunProgress::fail($payrollPeriod->id, 'The computation could not be started.');

                throw $e;
            }

            return response()->json([
                'status'  => 1,
                'message' => 'The computation of ' . count($ids) . ' employee' . (count($ids) === 1 ? '' : 's') . ' has started.',
                'data'    => PayrollRunProgress::get($payrollPeriod->id),
            ], 202);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function submit(SubmitPayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if (PayrollRunProgress::isActive($payrollPeriod->id)) {
                return $this->unprocessable('A computation is still running. Wait for it to finish before submitting.');
            }

            $period = $this->run->submit($request, $payrollPeriod, $request->validated('note'));

            // X1: every Admin who can approve the run is told it is waiting
            $this->safely(fn () => $this->notifier->submittedForApproval($period, $request->user()));

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll run was sent to Admin for approval.',
                'data'    => $this->run->periodInfo($period, $request->user()),
            ]);
        } catch (DomainException $e) {
            // X1: a submit refused because of open problems also raises the readiness alert
            if ($payrollPeriod->isComputable()) {
                $this->safely(fn () => $this->notifier->readinessIssues($payrollPeriod, $this->attendance->readiness($payrollPeriod)));
            }

            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function breakdown(Request $request, PayrollDetail $payrollDetail): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollDetail) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll result retrieved successfully.',
                'data'    => $this->run->breakdown($payrollDetail),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function hold(HoldPayrollDetailRequest $request, PayrollDetail $payrollDetail): JsonResponse
    {
        try {
            $held = $request->boolean('held');

            $this->run->hold($request, $payrollDetail, $held, $request->validated('hold_reason'));

            return response()->json([
                'status'  => 1,
                'message' => $held ? 'The employee is on hold and left out of this run.' : 'The hold was lifted.',
                'data'    => ['id' => $payrollDetail->id, 'held' => $held, 'hold_reason' => $payrollDetail->hold_reason],
            ]);
        } catch (DomainException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** A failed notification must never break a payroll action. */
    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            Log::error('Payroll notification failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    private function unprocessable(string $message): JsonResponse
    {
        return response()->json(['status' => 0, 'message' => $message], 422);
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