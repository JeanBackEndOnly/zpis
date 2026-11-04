<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayrollReportRequest;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollReportExporter;
use App\Services\Payroll\PayrollReportService;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Payroll reports (step P10 for Payroll, step A7 for Admin read only).
 * The same controller serves both route groups; the policy allows Payroll and Admin.
 *
 *   GET /payroll/reports/options            GET /admin/reports/options
 *   GET /payroll/reports/{report}           GET /admin/reports/{report}
 *   GET /payroll/reports/{report}/export    GET /admin/reports/{report}/export   (PDF, Excel or CSV, logged)
 *
 * Nothing here changes payroll data. The only thing written is the audit row of an export.
 */
class PayrollReportsController extends Controller
{
    public function __construct(
        private readonly PayrollReportService $reports,
        private readonly PayrollReportExporter $exporter,
    ) {
    }

    public function options(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewReports', PayrollPeriod::class) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Report options retrieved successfully.',
                'data'    => $this->reports->options(),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(PayrollReportRequest $request, string $report): JsonResponse
    {
        try {
            return response()->json([
                'status'  => 1,
                'message' => 'Report retrieved successfully.',
                'data'    => $this->reports->build($report, $request->filters()),
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function export(PayrollReportRequest $request, string $report): Response|JsonResponse
    {
        try {
            $format  = (string) $request->validated('format');
            $filters = $request->filters();

            $data    = $this->reports->build($report, $filters);
            $content = $this->exporter->make($data, $format, PersonName::user($request->user()));

            // Every export is recorded (who, which report, which filters)
            DB::transaction(function () use ($request, $report, $format, $filters, $data) {
                PayrollAudit::record(
                    $request,
                    PayrollAudit::EXPORTED,
                    $this->reports->subject($report, $filters),
                    null,
                    [
                        'report'  => $report,
                        'format'  => $format,
                        'rows'    => count($data['rows']),
                        'filters' => $filters,
                    ],
                );
            });

            return response($content, 200, [
                'Content-Type'           => PayrollReportExporter::FORMATS[$format],
                'Content-Disposition'    => 'attachment; filename="' . $this->reports->fileName($data, $filters, $format) . '"',
                'Cache-Control'          => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->unprocessable($e->getMessage());
        } catch (\Throwable $e) {
            return $this->serverError($e);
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