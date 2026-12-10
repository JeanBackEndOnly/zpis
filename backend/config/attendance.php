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
    | Minimum wait before the next scan (minutes)
    |--------------------------------------------------------------------------
    | A scan sooner than this after the last punch is ignored (nobody is counted twice).
    | 1 minute by default.
    */
    'timeout_after_minutes' => (int) env('ATTENDANCE_TIMEOUT_AFTER_MINUTES', 1),

    /*
    |--------------------------------------------------------------------------
    | The four punches of a shift (day shift or night shift)
    |--------------------------------------------------------------------------
    | The kiosk has only Check-In and Check-Out. Every shift has four punches, always in this order:
    |   1. Check-In   -> Time in
    |   2. Check-Out  -> Time out (break)
    |   3. Check-In   -> Time in (back from break)
    |   4. Check-Out  -> Time out (end of the shift)
    | The break does not depend on the time of day, so night shifts work the same way.
    | A shift that crosses midnight stays on the row of the day it started.
    */

    /*
    |--------------------------------------------------------------------------
    | How long a shift stays open (hours)
    |--------------------------------------------------------------------------
    | A scan after midnight belongs to the shift that started the evening before while that shift is
    | still open. A shift stays open until its scheduled end plus "late_checkout_hours"; when the employee
    | has no schedule it stays open "max_shift_hours" after the time in. After that a Check-In starts a
    | new shift (so someone who forgot to check out is not stuck on the old row).
    |
    |     ATTENDANCE_LATE_CHECKOUT_HOURS=4
    |     ATTENDANCE_MAX_SHIFT_HOURS=14
    */
    'late_checkout_hours' => (int) env('ATTENDANCE_LATE_CHECKOUT_HOURS', 4),
    'max_shift_hours'     => (int) env('ATTENDANCE_MAX_SHIFT_HOURS', 14),

    /*
    |--------------------------------------------------------------------------
    | Break / lunch deduction (minutes)
    |--------------------------------------------------------------------------
    | Used by the Daily Time Record only when the employee did NOT scan out and in
    | for the break: this many minutes are taken off the hours worked of the day.
    | (When both break scans exist, the real break is used instead.)
    | Set 0 to turn the deduction off.
    |
    |     ATTENDANCE_BREAK_MINUTES=60
    */
    'break_minutes' => (int) env('ATTENDANCE_BREAK_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Break is deducted only after this many worked minutes
    |--------------------------------------------------------------------------
    | A short day (for example a half day, in at 08:00 and out at 12:00) has no
    | lunch break, so nothing is deducted unless the time worked inside the shift
    | reaches this many minutes. 300 = 5 hours.
    |
    |     ATTENDANCE_BREAK_DEDUCT_AFTER_MINUTES=300
    */
    'break_deduct_after_minutes' => (int) env('ATTENDANCE_BREAK_DEDUCT_AFTER_MINUTES', 300),

    /*
    |--------------------------------------------------------------------------
    | Trusted time (protects against changing the computer clock)
    |--------------------------------------------------------------------------
    | Attendance is stamped with the real time, not with the clock of the computer that runs the
    | server, so setting the Windows / Linux time back does not make anybody "on time".
    | See App\Services\Attendance\TrustedClock for how it works.
    |
    |     ATTENDANCE_TRUSTED_TIME=true
    |     ATTENDANCE_CLOCK_TOLERANCE_SECONDS=120
    |     ATTENDANCE_TIME_SOURCES=https://www.google.com,https://www.cloudflare.com
    |
    | The sources only need to answer with a "Date" header. The default list ends with two plain-http
    | addresses (made for connectivity checks) so it still works on a computer that has no SSL certificate
    | bundle installed (a common problem with XAMPP on Windows).
    */
    'trusted_time' => (bool) env('ATTENDANCE_TRUSTED_TIME', true),

    'clock_tolerance_seconds' => (int) env('ATTENDANCE_CLOCK_TOLERANCE_SECONDS', 120),

    'time_sources' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'ATTENDANCE_TIME_SOURCES',
            'https://www.google.com,https://www.cloudflare.com,http://connectivitycheck.gstatic.com/generate_204,http://www.msftconnecttest.com/connecttest.txt'
        ))
    ))),

];