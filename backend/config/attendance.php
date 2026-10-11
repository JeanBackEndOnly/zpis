<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kiosk access key
    |--------------------------------------------------------------------------
    |
    | The public attendance scan endpoints require this key in the
    | "X-Kiosk-Key" header (see App\Http\Middleware\KioskKey). Set it in .env:
    |
    |     ATTENDANCE_KIOSK_KEY=<long random string>
    |
    | Generate one with:  php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    | Enter the same key once on each kiosk browser when it asks for it.
    |
    */
    'kiosk_key' => env('ATTENDANCE_KIOSK_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Allowed kiosk IP addresses
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs or CIDR ranges that may use the public scan endpoints,
    | for example the office network:
    |
    |     ATTENDANCE_KIOSK_ALLOWED_IPS=192.168.1.0/24,203.0.113.10
    |
    | Empty = any IP (the kiosk key is still required). If the app runs behind a
    | reverse proxy, configure Laravel's trusted proxies first, otherwise every
    | request appears to come from the proxy.
    |
    */
    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ATTENDANCE_KIOSK_ALLOWED_IPS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Late grace period (minutes)
    |--------------------------------------------------------------------------
    | Minutes after the schedule start before a check-in counts as late.
    */
    'late_grace_minutes' => (int) env('ATTENDANCE_LATE_GRACE_MINUTES', 0),

    /*
    |--------------------------------------------------------------------------
    | Minimum wait before time-out (minutes)
    |--------------------------------------------------------------------------
    | A scan sooner than this after the time-in is ignored.
    */
    'timeout_after_minutes' => (int) env('ATTENDANCE_TIMEOUT_AFTER_MINUTES', 5),

];