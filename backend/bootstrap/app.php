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
        // Exports get a tighter limit of their own later (step X3).
        RateLimiter::for('payroll', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'hr' => \App\Http\Middleware\HrMiddleware::class,
            'head' => \App\Http\Middleware\HeadMiddleware::class,
            'employee' => \App\Http\Middleware\EmployeeMiddleware::class,
            'payroll' => \App\Http\Middleware\PayrollMiddleware::class, // F1: the payroll role check, now registered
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