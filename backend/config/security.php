<?php

/*
|--------------------------------------------------------------------------
| Security hardening (payroll step X3)
|--------------------------------------------------------------------------
| Everything here can be changed from .env, no code needed.
*/

return [

    /*
    | HTTPS only. When true:
    |  - a request that did not arrive over HTTPS is refused (API: 426 JSON, web pages: redirected),
    |  - every generated link uses https://,
    |  - the browser is told to always use HTTPS for this site (Strict-Transport-Security header).
    | Default: on in production, off everywhere else so a computer on http://localhost still works.
    | Behind a load balancer or reverse proxy, also set TRUSTED_PROXIES (see .env.example).
    */
    'force_https' => (bool) env('FORCE_HTTPS', env('APP_ENV', 'production') === 'production'),

    // Seconds the browser remembers "HTTPS only" (31536000 = 1 year)
    'hsts_max_age' => (int) env('HSTS_MAX_AGE', 31536000),

    // Paths that stay reachable without HTTPS (the health check used by monitoring)
    'https_except' => ['up'],

    /*
    | Request limits (per signed-in user) for the routes that hand out lots of data.
    | The ordinary payroll limit (120 per minute) stays as it is; these are tighter on top of it.
    */
    'limits' => [
        // Report exports (PDF, Excel, CSV): contribution reports carry government ID numbers
        'exports_per_minute' => (int) env('EXPORTS_PER_MINUTE', 6),
        'exports_per_hour'   => (int) env('EXPORTS_PER_HOUR', 40),

        // Opening or downloading payslip PDF files
        'payslip_files_per_minute' => (int) env('PAYSLIP_FILES_PER_MINUTE', 30),
        'payslip_files_per_hour'   => (int) env('PAYSLIP_FILES_PER_HOUR', 300),
    ],
];