<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payroll step X3: HTTPS only.
 *
 * Active when config('security.force_https') is true (default: production). A plain http:// request is never
 * served, so passwords, tokens and payroll data never travel in the clear:
 *  - API calls (/api/...) get 426 "Upgrade Required" as JSON. They are NOT redirected, because a browser would
 *    resend the login or the token to the redirect target, and a redirected POST can lose its body.
 *  - Any other page is redirected (301 for GET/HEAD, 308 for the rest) to the https:// address.
 *
 * Paths listed in config('security.https_except') (the /up health check) are let through.
 */
class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.force_https') || $request->secure() || $this->isExcepted($request)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'status'  => 0,
                'message' => 'HTTPS is required. Use the https:// address of this system.',
            ], 426, ['Upgrade' => 'TLS/1.2, HTTP/1.1', 'Connection' => 'Upgrade']);
        }

        return redirect()->secure($request->getRequestUri(), $request->isMethodSafe() ? 301 : 308);
    }

    private function isExcepted(Request $request): bool
    {
        foreach ((array) config('security.https_except', []) as $path) {
            if ($request->is(trim((string) $path, '/'))) {
                return true;
            }
        }

        return false;
    }
}