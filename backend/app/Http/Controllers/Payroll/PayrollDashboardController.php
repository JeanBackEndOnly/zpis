<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Payroll Dashboard (step P11, Payroll role).
 *
 *   GET /payroll/dashboard             the current period
 *   GET /payroll/dashboard?period_id=  another period
 */
class PayrollDashboardController extends Controller
{
    public function __construct(private readonly PayrollDashboardService $dashboard)
    {
    }

    public function show(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollPeriod::class) !== true) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'period_id' => ['nullable', 'integer', 'exists:payroll_periods,id'],
            ], [
                'period_id.exists' => 'That payroll period does not exist.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => 0,
                    'message' => $validator->errors()->first(),
                    'errors'  => $validator->errors(),
                ], 422);
            }

            return response()->json([
                'status'  => 1,
                'message' => 'Payroll dashboard retrieved successfully.',
                'data'    => $this->dashboard->summary($request->filled('period_id') ? $request->integer('period_id') : null),
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json(['status' => 0, 'message' => 'server error'], 500);
        }
    }
}