<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payroll step X3: browser protection headers on every response.
 *
 *  - Strict-Transport-Security: only when the request came over HTTPS and HTTPS-only is on.
 *  - X-Content-Type-Options, X-Frame-Options, Referrer-Policy: stop sniffing, framing and URL leaks.
 *  - Cache-Control: no-store on API responses, so a payslip or a report is not kept in a shared browser cache.
 *
 * A header that a controller already set (for example the Cache-Control of a file download) is never replaced.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'DENY',
            'Referrer-Policy'        => 'no-referrer',
        ];

        if (config('security.force_https') && $request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=' . (int) config('security.hsts_max_age', 31536000);
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Laravel always adds a default Cache-Control ("no-cache, private"), so look for what a controller chose
        if ($request->is('api/*') && ! $this->controllerChoseCaching($response)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function controllerChoseCaching(Response $response): bool
    {
        $cache = (string) $response->headers->get('Cache-Control', '');

        return $cache !== '' && ! in_array(trim($cache), ['no-cache, private', 'private, no-cache', 'no-cache'], true);
    }
}