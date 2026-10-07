<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the public attendance kiosk endpoints.
 * Only active when ATTENDANCE_KIOSK_KEY is set in .env.
 */
class KioskKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('attendance.kiosk_key');

        if ($key !== '' && ! hash_equals($key, (string) $request->header('X-Kiosk-Key'))) {
            return response()->json([
                'status' => 0,
                'code' => 'kiosk_key_required',
                'message' => 'This kiosk needs its access key.',
            ], 403);
        }

        return $next($request);
    }
}