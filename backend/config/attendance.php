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
    | A scan sooner than this after the last scan of the day is ignored.
    */
    'timeout_after_minutes' => (int) env('ATTENDANCE_TIMEOUT_AFTER_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Lunch window
    |--------------------------------------------------------------------------
    | The kiosk has only Check-In and Check-Out, and decides by itself which of the
    | four daily punches a scan is:
    |   1st Check-In                         -> Time in (AM)
    |   Check-Out inside this window         -> Time out (AM), going to lunch
    |   Check-In after the lunch time out    -> Time in (PM), back from lunch
    |   any other Check-Out                  -> Time out (PM), end of the day
    | A Check-Out counts as the lunch time out only when the employee timed in before
    | the window starts, has no lunch time out yet, and the shift has not ended yet.
    |
    |     ATTENDANCE_LUNCH_START=11:00
    |     ATTENDANCE_LUNCH_END=14:00
    */
    'lunch_start' => env('ATTENDANCE_LUNCH_START', '11:00'),
    'lunch_end'   => env('ATTENDANCE_LUNCH_END', '14:00'),

    /*
    |--------------------------------------------------------------------------
    | Break / lunch deduction (minutes)
    |--------------------------------------------------------------------------
    | Used by the Daily Time Record only when the employee did NOT scan out and in
    | for lunch: this many minutes are taken off the hours worked of the day.
    | (When both lunch scans exist, the real lunch is used instead.)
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

];