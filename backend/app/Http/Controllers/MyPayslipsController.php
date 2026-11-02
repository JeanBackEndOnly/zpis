<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use App\Services\Payroll\MyPayslipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * My Payslip (step E1), the same for every signed-in role. Only own payslips, only after release.
 *
 *   GET /api/my-payslips                      list (?year=2026&month=6), newest first
 *   GET /api/my-payslips/{payslip}            the contents for the screen
 *   GET /api/my-payslips/{payslip}/file       the PDF (inline for opening and printing, ?download=1 to download)
 */
class MyPayslipsController extends Controller
{
    public function __construct(private readonly MyPayslipService $payslips)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'year'  => ['nullable', 'integer', 'min:2000', 'max:2100'],
                'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            ]);

            return response()->json([
                'status'  => 1,
                'message' => 'Payslips retrieved successfully.',
                'data'    => $this->payslips->list(
                    $request->user(),
                    isset($validated['year']) ? (int) $validated['year'] : null,
                    isset($validated['month']) ? (int) $validated['month'] : null,
                ),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Request $request, Payslip $payslip): JsonResponse
    {
        try {
            if (! MyPayslipService::canOpen($request->user(), $payslip)) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payslip retrieved successfully.',
                'data'    => $this->payslips->show($request, $payslip),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function file(Request $request, Payslip $payslip): Response|JsonResponse
    {
        try {
            if (! MyPayslipService::canOpen($request->user(), $payslip)) {
                return $this->forbidden();
            }

            $download = $request->boolean('download');
            $file     = $this->payslips->file($request, $payslip, $download);

            return response($file['content'], 200, [
                'Content-Type'           => 'application/pdf',
                'Content-Disposition'    => ($download ? 'attachment' : 'inline') . '; filename="' . $file['filename'] . '"',
                'Cache-Control'          => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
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