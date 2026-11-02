<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Services\Payroll\AllPayslipsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * All Payslips for HR (step H2). Released payslips of every employee, never drafts.
 *
 *   GET /api/hr/payslips/options          periods and departments for the filters
 *   GET /api/hr/payslips                  list (?search=&department_id=&period_id=&page=&per_page=)
 *   GET /api/hr/payslips/{payslip}        the contents for the screen (logged: who opened whose payslip)
 *   GET /api/hr/payslips/{payslip}/file   the PDF (inline for opening and printing, ?download=1 to download)
 *
 * Every action goes through PayslipPolicy, so a draft payslip answers 403 for HR.
 */
class PayslipsController extends Controller
{
    public function __construct(private readonly AllPayslipsService $payslips)
    {
    }

    public function options(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', Payslip::class) !== true) {
                return $this->forbidden();
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Filters retrieved successfully.',
                'data'    => $this->payslips->options($request->user()),
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', Payslip::class) !== true) {
                return $this->forbidden();
            }

            $validated = $request->validate([
                'search'        => ['nullable', 'string', 'max:100'],
                'department_id' => ['nullable', 'integer', 'min:1'],
                'period_id'     => ['nullable', 'integer', 'min:1'],
                'page'          => ['nullable', 'integer', 'min:1'],
                'per_page'      => ['nullable', 'integer', 'min:1', 'max:100'],
            ]);

            return response()->json([
                'status'  => 1,
                'message' => 'Payslips retrieved successfully.',
                'data'    => $this->payslips->list($request->user(), $validated),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Request $request, Payslip $payslip): JsonResponse
    {
        try {
            if ($request->user()?->can('view', $payslip) !== true) {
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
            if ($request->user()?->can('view', $payslip) !== true) {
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