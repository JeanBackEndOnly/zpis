<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\GeneratePayslipsRequest;
use App\Http\Requests\Payroll\ReissuePayslipRequest;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Services\Payroll\PayslipService;
use App\Support\Payroll\PersonName;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Payslip generation (step P7, Payroll role).
 *
 *   GET  /payroll/payroll-periods/{payroll_period}/payslips            who has a payslip and its state
 *   POST /payroll/payroll-periods/{payroll_period}/payslips/generate   make draft payslips (all, or employee_ids)
 *   GET  /payroll/details/{payroll_detail}/payslip-preview             draft PDF without saving anything
 *   GET  /payroll/payslips/{payslip}/file                              the PDF (?download=1 to download)
 *   POST /payroll/payslips/{payslip}/reprint                           the same file again, logged
 *   POST /payroll/payslips/{payslip}/reissue                           make the file again from the saved copy (reason)
 */
class PayrollPayslipsController extends Controller
{
    public function __construct(private readonly PayslipService $payslips)
    {
    }

    public function index(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollPeriod) !== true) {
                return $this->forbidden();
            }

            $details = PayrollDetail::query()
                ->where('payroll_period_id', $payrollPeriod->id)
                ->where('held', false)
                ->with(['employee' => fn ($q) => $q->withTrashed()->with([
                    'user:id,first_name,middle_name,last_name,suffix',
                    'department:id,department_name',
                ])])
                ->get();

            $slips = Payslip::query()->where('payroll_period_id', $payrollPeriod->id)->get()->keyBy('payroll_detail_id');

            $rows = $details->map(function (PayrollDetail $d) use ($slips) {
                $s = $slips->get($d->id);

                return [
                    'detail_id'     => $d->id,
                    'employee_id'   => $d->employee_id,
                    'employment_id' => $d->employee?->employment_id,
                    'full_name'     => PersonName::employee($d->employee),
                    'department'    => $d->employee?->department?->department_name,
                    'net_pay'       => (string) $d->net_pay,
                    'payslip'       => $s ? [
                        'id'              => $s->id,
                        'state'           => $s->isReleased() ? 'released' : 'draft',
                        'generated_at'    => $s->generated_at?->toIso8601String(),
                        'released_at'     => $s->released_at?->toIso8601String(),
                        'first_viewed_at' => $s->first_viewed_at?->toIso8601String(),
                        'reissue_count'   => $s->reissue_count,
                    ] : null,
                ];
            })->sortBy('full_name', SORT_NATURAL | SORT_FLAG_CASE)->values();

            return response()->json([
                'status'  => 1,
                'message' => 'Payslips retrieved successfully.',
                'data'    => [
                    'period'  => [
                        'id'           => $payrollPeriod->id,
                        'period_start' => $payrollPeriod->period_start->toDateString(),
                        'period_end'   => $payrollPeriod->period_end->toDateString(),
                        'status'       => $payrollPeriod->status,
                    ],
                    'summary' => [
                        'employees' => $rows->count(),
                        'draft'     => $rows->where('payslip.state', 'draft')->count(),
                        'released'  => $rows->where('payslip.state', 'released')->count(),
                        'missing'   => $rows->whereNull('payslip')->count(),
                    ],
                    'rows'    => $rows,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function generate(GeneratePayslipsRequest $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        try {
            $result = $this->payslips->generatePeriod($payrollPeriod, $request->validated('employee_ids'), $request->user());

            if ($result['generated'] === 0) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'No payslip was made. ' . (reset($result['skipped']) ?: 'There are no results to make payslips from.'),
                    'data'    => $result,
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => $result['generated'] . ' draft payslip' . ($result['generated'] === 1 ? '' : 's') . ' made.',
                'data'    => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function preview(Request $request, PayrollDetail $payrollDetail): Response|JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payrollDetail) !== true) {
                return $this->forbidden();
            }

            return $this->pdf($this->payslips->preview($request, $payrollDetail), 'inline');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function file(Request $request, Payslip $payslip): Response|JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payslip) !== true) {
                return $this->forbidden();
            }

            $download = $request->boolean('download');

            return $this->pdf(
                $this->payslips->open($request, $payslip, $download ? 'download' : 'view'),
                $download ? 'attachment' : 'inline'
            );
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function reprint(Request $request, Payslip $payslip): Response|JsonResponse
    {
        try {
            if ($request->user()?->can('reprint', $payslip) !== true) {
                return $this->forbidden();
            }

            return $this->pdf($this->payslips->open($request, $payslip, 'reprint'), 'attachment');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function reissue(ReissuePayslipRequest $request, Payslip $payslip): JsonResponse
    {
        try {
            $payslip = $this->payslips->reissue($request, $payslip, $request->validated('reason'));

            return response()->json([
                'status'  => 1,
                'message' => 'The payslip file was made again.',
                'data'    => ['id' => $payslip->id, 'reissue_count' => $payslip->reissue_count],
            ]);
        } catch (DomainException $e) {
            return response()->json(['status' => 0, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** @param array{content: string, filename: string} $file */
    private function pdf(array $file, string $disposition): Response
    {
        return response($file['content'], 200, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => $disposition . '; filename="' . $file['filename'] . '"',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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