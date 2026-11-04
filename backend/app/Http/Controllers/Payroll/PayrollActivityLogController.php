<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollActivityLogService;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Payroll Activity Log (step P12, Payroll role).
 *
 *   GET /payroll/activity-log
 *       ?period_id=&employee_id=&user_id=&action=&override=1&date_from=&date_to=&search=&page=&per_page=
 *
 * Only payroll events (audit_logs.module = payroll). Admin reads everything on the Audit Log page.
 */
class PayrollActivityLogController extends Controller
{
    public function __construct(private readonly PayrollActivityLogService $log)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', PayrollPeriod::class) !== true) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'period_id'   => ['nullable', 'integer', 'exists:payroll_periods,id'],
                'employee_id' => ['nullable', 'integer', 'exists:employee_information,id'],
                'user_id'     => ['nullable', 'integer'],
                'action'      => ['nullable', Rule::in(PayrollAudit::ACTIONS)],
                'override'    => ['nullable', 'boolean'],
                'date_from'   => ['nullable', 'date_format:Y-m-d'],
                'date_to'     => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
                'search'      => ['nullable', 'string', 'max:100'],
                'page'        => ['nullable', 'integer', 'min:1'],
                'per_page'    => ['nullable', 'integer', 'min:1', 'max:100'],
            ], [
                'date_from.date_format'  => 'The start date must use the format YYYY-MM-DD.',
                'date_to.date_format'    => 'The end date must use the format YYYY-MM-DD.',
                'date_to.after_or_equal' => 'The end date must be on or after the start date.',
                'action.in'              => 'That is not a payroll action.',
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
                'message' => 'Payroll activity retrieved successfully.',
                'data'    => $this->log->list(
                    $validator->validated(),
                    $request->integer('page', 1),
                    $request->integer('per_page', 15),
                ),
                'filters' => $this->log->filters(),
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json(['status' => 0, 'message' => 'server error'], 500);
        }
    }
}