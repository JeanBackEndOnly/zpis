<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\ApprovePayrollRequest;
use App\Http\Requests\Payroll\RejectPayrollRequest;
use App\Http\Requests\Payroll\ReleasePayrollRequest;
use App\Http\Requests\Payroll\ReopenPayrollRequest;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollApprovalService;
use App\Services\Payroll\PayrollRunService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Payroll Approvals (step A4, Admin).
 *
 *   GET  /admin/payroll-approvals                               runs waiting (?scope=released | all)
 *   GET  /admin/payroll-approvals/{payroll_period}              review: totals and per-employee results
 *   GET  /admin/payroll-results/{payroll_detail}                one employee's full breakdown
 *   POST /admin/payroll-approvals/{payroll_period}/approve      optional approval_remark
 *   POST /admin/payroll-approvals/{payroll_period}/reject       rejection_remark required
 *   POST /admin/payroll-approvals/{payroll_period}/release      lock, ledger, payslips, notifications
 *   POST /admin/payroll-approvals/{payroll_period}/reopen       reopen_reason required (logged as an override)
 */
class PayrollApprovalsController extends Controller
{
    public function __construct(
        private readonly PayrollApprovalService $approvals,
        private readonly PayrollRunService $run,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollPeriod::class) !== true) {
                return $this->forbidden();
            }

            $scope = in_array($request->query('scope'), ['released', 'all'], true) ? $request->query('scope') : 'waiting';

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll runs retrieved successfully.',
                'data'    => $this->approvals->list($scope, $request->user()),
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
                'message' => 'Payroll run retrieved successfully.',
                'data'    => $this->approvals->show($payrollPeriod, $request->only([
                    'department_id', 'unit_section_id', 'employee', 'employee_id',
                    'status', 'flagged', 'page', 'per_page',
                ]), $request->user()),
            ]);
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

    public function approve(ApprovePayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->approvals->approve($request, $payrollPeriod, $request->validated('approval_remark'));

            return $this->done('The payroll run was approved. The attendance of the period is now locked.', $period, $request);
        } catch (DomainException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function reject(RejectPayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->approvals->reject($request, $payrollPeriod, $request->validated('rejection_remark'));

            return $this->done('The payroll run was rejected and sent back to Payroll.', $period, $request);
        } catch (DomainException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function release(ReleasePayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $result = $this->approvals->release($request, $payrollPeriod);

            return response()->json([
                'status'  => 1,
                'message' => 'The payroll was released. ' . $result['payslips'] . ' payslip' . ($result['payslips'] === 1 ? '' : 's') . ' published.',
                'data'    => $this->approvals->summary($result['period'], $request->user())
                    + ['payslips' => $result['payslips'], 'ledger_lines' => $result['ledger_lines']],
            ]);
        } catch (DomainException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function reopen(ReopenPayrollRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $period = $this->approvals->reopen($request, $payrollPeriod, $request->validated('reopen_reason'));

            return $this->done('The period was reopened. Payroll can now correct and resubmit it.', $period, $request);
        } catch (DomainException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    private function done(string $message, PayrollPeriod $period, Request $request): JsonResponse
    {
        return response()->json([
            'status'  => 1,
            'message' => $message,
            'data'    => $this->approvals->summary($period->fresh(['creator', 'submitter', 'approver', 'releaser', 'reopener']), $request->user()),
        ]);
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