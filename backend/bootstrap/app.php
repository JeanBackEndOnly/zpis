<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Announcement attachments (signed links, no login header needed). See routes/announcement_files.php
            Route::middleware('api')->prefix('api')->group(base_path('routes/announcement_files.php'));

            // Notifications for every signed-in role. See routes/notifications.php
            Route::middleware('api')->prefix('api')->group(base_path('routes/notifications.php'));

            // Payroll role only (payroll group). See routes/payroll.php
            Route::middleware('api')->prefix('api')->group(base_path('routes/payroll.php'));

            // My Payslip for every signed-in role. See routes/payslips.php
            Route::middleware('api')->prefix('api')->group(base_path('routes/payslips.php'));
        },
    )
    ->booting(function () {
        // Login: 5 attempts per minute per email + IP combination
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                strtolower((string) $request->input('email')) . '|' . $request->ip()
            );
        });

        // General authenticated API: 60 requests per minute per user
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Attendance kiosk (public): 30 scans per minute per IP, matching is CPU heavy
        RateLimiter::for('attendance', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        // Notification bell (polls the unread count): 120 requests per minute per user
        RateLimiter::for('notifications', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Admin routes: 120 requests per minute per user
        RateLimiter::for('admin', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // HR routes: 120 requests per minute per user
        RateLimiter::for('hr', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Head routes: 120 requests per minute per user
        RateLimiter::for('head', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Employee routes: 120 requests per minute per user
        RateLimiter::for('employee', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Payroll routes: 120 requests per minute per user (F1).
        RateLimiter::for('payroll', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // X3: report exports (PDF, Excel, CSV) are limited much tighter than normal requests, per minute AND per hour,
        // because a contribution report carries government ID numbers. Values: config/security.php
        RateLimiter::for('payroll-exports', function (Request $request) {
            $who = 'export|' . ($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute((int) config('security.limits.exports_per_minute', 6))->by($who),
                Limit::perHour((int) config('security.limits.exports_per_hour', 40))->by($who),
            ];
        });

        // X3: opening or downloading payslip files. Fast enough for a person, too slow for a script that harvests payslips.
        RateLimiter::for('payslip-files', function (Request $request) {
            $who = 'payslip-file|' . ($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute((int) config('security.limits.payslip_files_per_minute', 30))->by($who),
                Limit::perHour((int) config('security.limits.payslip_files_per_hour', 300))->by($who),
            ];
        });
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // X3: behind a reverse proxy or load balancer, trust it so the app knows the visitor used HTTPS.
        // TRUSTED_PROXIES=* (any proxy) or a comma separated list of proxy IP addresses. Empty = no proxy.
        $proxies = trim((string) env('TRUSTED_PROXIES', ''));

        if ($proxies !== '') {
            $middleware->trustProxies(
                at: $proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies))))
            );
        }

        // X3: HTTPS only (when switched on in config/security.php) and browser protection headers, on every request.
        // EnforceHttps goes first so a plain http:// request is refused before anything else runs.
        $middleware->prepend(\App\Http\Middleware\EnforceHttps::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // X3: the role walls run BEFORE a route's {id} is looked up. Without this, a person of the wrong role who
        // asks for /payroll/pay-profiles/42 gets 404 for an id that does not exist and 403 for one that does,
        // which tells them which records exist. Now every wrong role simply gets 403.
        foreach ([
            \App\Http\Middleware\AdminMiddleware::class,
            \App\Http\Middleware\HrMiddleware::class,
            \App\Http\Middleware\HeadMiddleware::class,
            \App\Http\Middleware\EmployeeMiddleware::class,
            \App\Http\Middleware\PayrollMiddleware::class,
        ] as $roleWall) {
            $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: $roleWall);
        }

        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'hr' => \App\Http\Middleware\HrMiddleware::class,
            'head' => \App\Http\Middleware\HeadMiddleware::class,
            'employee' => \App\Http\Middleware\EmployeeMiddleware::class,
            'payroll' => \App\Http\Middleware\PayrollMiddleware::class, // F1: the payroll role check, now registered
            'https' => \App\Http\Middleware\EnforceHttps::class, // X3
            'kiosk' => \App\Http\Middleware\KioskKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Always return JSON errors (401, 403, 404, 429...) for API routes,
        // even if the client forgets the "Accept: application/json" header
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });
    })
    ->create();