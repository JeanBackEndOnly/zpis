<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmployeeMiddleware
{
    /**
     * Handle an incoming request.
     *
     * The /employee/... routes are the self-service pages (dashboard, my schedule, my 201 file).
     * Payroll staff are normal employees who also do payroll, so the Payroll role is allowed in
     * too (payroll step F1). They only ever reach their OWN records: the controllers read the
     * signed-in user.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if (! $user || ! $user->hasRole(User::ROLE_EMPLOYEE, User::ROLE_PAYROLL)) {
            abort(403, 'Employee Access Only');
        }

        return $next($request);
    }
}