<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/payroll/access
 *
 * F1: confirms the signed-in user is allowed into the payroll group.
 * Only the Payroll role passes the "payroll" middleware, everyone else gets 403.
 * Real payroll endpoints are added to routes/payroll.php step by step.
 */
class AccessController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'status'  => 1,
            'message' => 'Payroll access confirmed.',
            'data'    => [
                'user_id' => $request->user()->id,
                'role'    => $request->user()->user_role,
            ],
        ]);
    }
}