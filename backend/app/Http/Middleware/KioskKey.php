<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the public attendance kiosk endpoints.
 * 1) Optional IP allow-list: ATTENDANCE_KIOSK_ALLOWED_IPS (config/attendance.php).
 * 2) Access key: ATTENDANCE_KIOSK_KEY, sent by the kiosk in the X-Kiosk-Key header.
 * The key comes from ATTENDANCE_KIOSK_KEY (config/attendance.php).
 * If no key is set, the kiosk is open in local/testing environments only;
 * in any other environment (production) it is refused until a key is set.
 */
class KioskKey
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only kiosks on the allowed network may scan (empty list = no IP restriction)
        $allowed = (array) config('attendance.allowed_ips', []);

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            return response()->json([
                'status' => 0,
                'code' => 'kiosk_ip_not_allowed',
                'message' => 'Attendance scanning is not available from this location.',
            ], 403);
        }

        $key = (string) config('attendance.kiosk_key');

        // Fail closed: never leave the public scan endpoints open in production
        if ($key === '' && ! app()->environment(['local', 'testing'])) {
            return response()->json([
                'status' => 0,
                'code' => 'kiosk_not_configured',
                'message' => 'Attendance kiosk is not configured. Please contact IT.',
            ], 503);
        }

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