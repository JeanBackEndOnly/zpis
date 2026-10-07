<?php

use App\Http\Controllers\Admin\DepartmentsController;
use App\Http\Controllers\Admin\EmployeeProfileController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\UnitSectionController;
use App\Http\Controllers\Admin\ScheduleTemplateController;
use App\Http\Controllers\Admin\EmployeeScheduleController;
use App\Http\Controllers\Admin\LeaveDetailsController;
use App\Http\Controllers\Admin\Personnel201FilesController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\BiometricController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\AttendanceKioskController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\LeaveRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


// Public routes (strict limit to block brute-force login attempts)
Route::post('/login', [AuthenticationController::class, 'login'])
    ->middleware('throttle:login');

// Attendance kiosk (public page): scan a fingerprint or a face to time in / time out
Route::middleware(['kiosk', 'throttle:attendance'])
    ->prefix('attendance')
    ->group(function () {
        Route::post('scan/fingerprint', [AttendanceKioskController::class, 'scanFingerprint'])
            ->name('attendance.scan.fingerprint');
        Route::post('scan/face', [AttendanceKioskController::class, 'scanFace'])
            ->name('attendance.scan.face');
    });

// Protected routes (require a valid Sanctum token)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthenticationController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Employee self-service: file and follow your own leave requests
    Route::apiResource('leave-requests', LeaveRequestController::class)
        ->parameters(['leave-requests' => 'leave_detail'])
        ->only(['index', 'store', 'show']);

    // Cancel instead of delete: pending -> cancelled, approved -> cancellation requested
    Route::put('leave-requests/{leave_detail}/cancel', [LeaveRequestController::class, 'cancel'])
        ->whereNumber('leave_detail')
        ->name('leave-requests.cancel');

    // Accounts: Admin and HR (UserPolicy decides who can do what)
    Route::prefix('admin')->group(function () {
        Route::apiResource('users', UsersController::class)
            ->only(['index', 'store', 'show', 'update', 'destroy']);

        // System setup: Admin and HR can view (HR is view-only). The policies check the role.
        Route::apiResource('departments', DepartmentsController::class)->only(['index', 'show']);
        Route::apiResource('unit-sections', UnitSectionController::class)->only(['index', 'show']);
        Route::apiResource('positions', PositionController::class)->only(['index', 'show']);

        // Attendance: Admin and HR can view logs and the DTR by date range (view only here)
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/dtr', [AttendanceController::class, 'dtr'])->name('attendance.dtr');
        Route::get('attendance/employees', [AttendanceController::class, 'employees'])->name('attendance.employees');

        // Leave: Admin and HR can view all (read only for admin). LeaveDetailPolicy decides who
        // may approve / disapprove / void (HR only, never your own request). No hard delete.
        Route::apiResource('leave-details', LeaveDetailsController::class)
            ->parameters(['leave-details' => 'leave_detail'])
            ->only(['index', 'show']);

        Route::put('leave-details/{leave_detail}/approve', [LeaveDetailsController::class, 'approve'])
            ->whereNumber('leave_detail')->name('leave-details.approve');
        Route::put('leave-details/{leave_detail}/disapprove', [LeaveDetailsController::class, 'disapprove'])
            ->whereNumber('leave_detail')->name('leave-details.disapprove');
        Route::put('leave-details/{leave_detail}/void', [LeaveDetailsController::class, 'void'])
            ->whereNumber('leave_detail')->name('leave-details.void');
    });

    // Admin-only routes
    Route::middleware(['admin', 'throttle:admin'])
        ->prefix('admin')
        ->group(function () {
            Route::apiResource('departments', DepartmentsController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('unit-sections', UnitSectionController::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('positions', PositionController::class)
                ->only(['store', 'update', 'destroy']);

                // Biometric Verify: who does this face / fingerprint belong to? (Admin and HR)
            Route::post('biometrics/identify/face', [BiometricController::class, 'identifyFace'])
                ->name('biometrics.identify.face');
            Route::post('biometrics/identify/fingerprint', [BiometricController::class, 'identifyFingerprint'])
                ->name('biometrics.identify.fingerprint');

            Route::apiResource('schedules', ScheduleTemplateController::class)
                ->parameters(['schedules' => 'schedule_template'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Personnel 201 files: every employee's documents
            Route::prefix('personnel-201-files')
                ->name('personnel-201-files.')
                ->group(function () {
                    Route::get('/', [Personnel201FilesController::class, 'index'])->name('index');
                    Route::get('me', [Personnel201FilesController::class, 'mine'])->name('mine');
                    Route::get('employee/{employee_information}', [Personnel201FilesController::class, 'show'])
                        ->whereNumber('employee_information')->name('show');
                    Route::post('employee/{employee_information}', [Personnel201FilesController::class, 'store'])
                        ->whereNumber('employee_information')->name('store');
                    Route::post('{personnel_file}', [Personnel201FilesController::class, 'update'])
                        ->whereNumber('personnel_file')->name('update');
                    Route::get('{personnel_file}/download', [Personnel201FilesController::class, 'download'])
                        ->whereNumber('personnel_file')->name('download');
                    Route::delete('{personnel_file}', [Personnel201FilesController::class, 'destroy'])
                        ->whereNumber('personnel_file')->name('destroy');
                });

            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            Route::get('employee-schedules/employees', [EmployeeScheduleController::class, 'employees']);
            Route::get('employee-schedules/roster', [EmployeeScheduleController::class, 'roster']);
            Route::get('employee-schedules/export', [EmployeeScheduleController::class, 'export']);

            Route::apiResource('employee-schedules', EmployeeScheduleController::class)
                ->parameters(['employee-schedules' => 'employee_schedule'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Employee profile page: one GET loads everything, one PUT per tab
            Route::prefix('employees/{user}')
                ->whereNumber('user')
                ->name('employees.')
                ->group(function () {
                    Route::get('/', [EmployeeProfileController::class, 'show'])->name('show');
                    Route::put('/personal', [EmployeeProfileController::class, 'updatePersonal'])->name('personal.update');
                    Route::put('/employment', [EmployeeProfileController::class, 'updateEmployment'])->name('employment.update');
                    Route::put('/leave', [EmployeeProfileController::class, 'updateLeave'])->name('leave.update');
                    Route::get('/audit-logs', [EmployeeProfileController::class, 'auditLogs'])->name('audit-logs');

                    // Biometrics tab: /admin/employees/{user}/biometrics
                    Route::get('/biometrics', [BiometricController::class, 'show'])->name('biometrics.show');
                    Route::post('/biometrics/fingerprint', [BiometricController::class, 'enrollFingerprint'])->name('biometrics.fingerprint');
                    Route::post('/biometrics/face', [BiometricController::class, 'enrollFace'])->name('biometrics.face');
                    Route::delete('/biometrics/{type}', [BiometricController::class, 'revoke'])
                        ->where('type', 'fingerprint|face')->name('biometrics.revoke');
                });

            Route::apiResource('announcements', AnnouncementController::class)
                ->only([
                    'index',
                    'store',
                    'show',
                    'update',
                    'destroy',
                ]);
        });
});