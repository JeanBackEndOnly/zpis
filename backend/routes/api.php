<?php

// ---------------------------------------------------------------------------
// Admin controllers (suffix "Admin")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Admin\AnnouncementController as AnnouncementControllerAdmin;
use App\Http\Controllers\Admin\AttendanceController as AttendanceControllerAdmin;
use App\Http\Controllers\Admin\BiometricController as BiometricControllerAdmin;
use App\Http\Controllers\Admin\DepartmentsController as DepartmentsControllerAdmin;
use App\Http\Controllers\Admin\EmployeeProfileController as EmployeeProfileControllerAdmin;
use App\Http\Controllers\Admin\EmployeeScheduleController as EmployeeScheduleControllerAdmin;
use App\Http\Controllers\Admin\LeaveDetailsController as LeaveDetailsControllerAdmin;
use App\Http\Controllers\Admin\OvertimeDetailsController as OvertimeDetailsControllerAdmin;
use App\Http\Controllers\Admin\Personnel201FilesController as Personnel201FilesControllerAdmin;
use App\Http\Controllers\Admin\PositionController as PositionControllerAdmin;
use App\Http\Controllers\Admin\ScheduleBatchController as ScheduleBatchControllerAdmin;
use App\Http\Controllers\Admin\ScheduleTemplateController as ScheduleTemplateControllerAdmin;
use App\Http\Controllers\Admin\UnitSectionController as UnitSectionControllerAdmin;
use App\Http\Controllers\Admin\UsersController as UsersControllerAdmin;

// ---------------------------------------------------------------------------
// HR controllers (suffix "Hr")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Hr\AnnouncementController as AnnouncementControllerHr;
use App\Http\Controllers\Hr\AttendanceController as AttendanceControllerHr;
use App\Http\Controllers\Hr\BiomentricController as BiometricControllerHr; // class name is spelled "Biomentric" in the project
use App\Http\Controllers\Hr\EmployeeProfileController as EmployeeProfileControllerHr;
use App\Http\Controllers\Hr\EmployeeScheduleController as EmployeeScheduleControllerHr;
use App\Http\Controllers\Hr\LeaveDetailsController as LeaveDetailsControllerHr;
use App\Http\Controllers\Hr\LeaveRequestController as LeaveRequestControllerHr;
use App\Http\Controllers\Hr\OvertimeDetailsController as OvertimeDetailsControllerHr;
use App\Http\Controllers\Hr\Personnel201FilesController as Personnel201FilesControllerHr;
use App\Http\Controllers\Hr\ScheduleBatchController as ScheduleBatchControllerHr;
use App\Http\Controllers\Hr\ScheduleTemplateController as ScheduleTemplateControllerHr;
use App\Http\Controllers\Hr\UsersController as UsersControllerHr;

// ---------------------------------------------------------------------------
// Shared / public controllers
// ---------------------------------------------------------------------------
use App\Http\Controllers\AttendanceKioskController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\OvertimeRequestController;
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

    // Employee self-service (every role, incl. Admin and HR): file and follow your own leave requests
    Route::apiResource('leave-requests', LeaveRequestController::class)
        ->parameters(['leave-requests' => 'leave_detail'])
        ->only(['index', 'store', 'show']);

    // Cancel instead of delete: pending -> cancelled, approved -> cancellation requested
    Route::put('leave-requests/{leave_detail}/cancel', [LeaveRequestController::class, 'cancel'])
        ->whereNumber('leave_detail')
        ->name('leave-requests.cancel');

    /*
    |----------------------------------------------------------------------
    | Admin AND HR (shared, unchanged): the policies check the role.
    | The current frontend still calls these /admin/... URLs for HR.
    | Once the frontend uses /hr/..., the HR-only parts here can be removed.
    |----------------------------------------------------------------------
    */
    Route::prefix('admin')->group(function () {
        Route::apiResource('users', UsersControllerAdmin::class)
            ->only(['index', 'store', 'show', 'update', 'destroy']);

        // System setup: Admin and HR can view (HR is view-only)
        Route::apiResource('departments', DepartmentsControllerAdmin::class)->only(['index', 'show']);
        Route::apiResource('unit-sections', UnitSectionControllerAdmin::class)->only(['index', 'show']);
        Route::apiResource('positions', PositionControllerAdmin::class)->only(['index', 'show']);

        // Attendance: view logs and the DTR by date range
        Route::get('attendance', [AttendanceControllerAdmin::class, 'index'])->name('attendance.index');
        Route::get('attendance/dtr', [AttendanceControllerAdmin::class, 'dtr'])->name('attendance.dtr');
        Route::get('attendance/employees', [AttendanceControllerAdmin::class, 'employees'])->name('attendance.employees');

        // Leave: view all. LeaveDetailPolicy decides who may approve / disapprove / void.
        Route::apiResource('leave-details', LeaveDetailsControllerAdmin::class)
            ->parameters(['leave-details' => 'leave_detail'])
            ->only(['index', 'show']);

        Route::put('leave-details/{leave_detail}/approve', [LeaveDetailsControllerAdmin::class, 'approve'])
            ->whereNumber('leave_detail')->name('leave-details.approve');
        Route::put('leave-details/{leave_detail}/disapprove', [LeaveDetailsControllerAdmin::class, 'disapprove'])
            ->whereNumber('leave_detail')->name('leave-details.disapprove');
        Route::put('leave-details/{leave_detail}/void', [LeaveDetailsControllerAdmin::class, 'void'])
            ->whereNumber('leave_detail')->name('leave-details.void');
    });

    /*
    |----------------------------------------------------------------------
    | ADMIN only  ->  /admin/...   (AdminMiddleware)
    |----------------------------------------------------------------------
    */
    Route::middleware(['admin', 'throttle:admin'])
        ->prefix('admin')
        ->group(function () {
            // System management: full CRUD (Archive instead of delete if in use)
            Route::apiResource('departments', DepartmentsControllerAdmin::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('unit-sections', UnitSectionControllerAdmin::class)
                ->only(['store', 'update', 'destroy']);

            Route::apiResource('positions', PositionControllerAdmin::class)
                ->only(['store', 'update', 'destroy']);

            // Biometric Verify: who does this face / fingerprint belong to?
            Route::post('biometrics/identify/face', [BiometricControllerAdmin::class, 'identifyFace'])
                ->name('biometrics.identify.face');
            Route::post('biometrics/identify/fingerprint', [BiometricControllerAdmin::class, 'identifyFingerprint'])
                ->name('biometrics.identify.fingerprint');

            Route::apiResource('schedules', ScheduleTemplateControllerAdmin::class)
                ->parameters(['schedules' => 'schedule_template'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Schedule batches: view all. Approve / reject is the admin override
            // for HR's own schedule (a different user must review it).
            Route::get('schedule-batches', [ScheduleBatchControllerAdmin::class, 'index'])->name('schedule-batches.index');
            Route::get('schedule-batches/{schedule_batch}', [ScheduleBatchControllerAdmin::class, 'show'])
                ->whereNumber('schedule_batch')->name('schedule-batches.show');
            Route::put('schedule-batches/{schedule_batch}/approve', [ScheduleBatchControllerAdmin::class, 'approve'])
                ->whereNumber('schedule_batch')->name('schedule-batches.approve');
            Route::put('schedule-batches/{schedule_batch}/reject', [ScheduleBatchControllerAdmin::class, 'reject'])
                ->whereNumber('schedule_batch')->name('schedule-batches.reject');

            // Overtime: view all, request and cancel own.
            // Fixed paths must be registered BEFORE the resource.
            Route::get('overtime-details/mine', [OvertimeDetailsControllerAdmin::class, 'mine'])->name('overtime-details.mine');
            Route::post('overtime-details', [OvertimeDetailsControllerAdmin::class, 'store'])->name('overtime-details.store');
            Route::apiResource('overtime-details', OvertimeDetailsControllerAdmin::class)
                ->parameters(['overtime-details' => 'overtime_detail'])
                ->only(['index', 'show']);
            Route::put('overtime-details/{overtime_detail}/cancel', [OvertimeDetailsControllerAdmin::class, 'cancel'])
                ->whereNumber('overtime_detail')->name('overtime-details.cancel');

            // Personnel 201 files: every employee's documents
            Route::prefix('personnel-201-files')
                ->name('personnel-201-files.')
                ->group(function () {
                    Route::get('/', [Personnel201FilesControllerAdmin::class, 'index'])->name('index');
                    Route::get('me', [Personnel201FilesControllerAdmin::class, 'mine'])->name('mine');
                    Route::get('employee/{employee_information}', [Personnel201FilesControllerAdmin::class, 'show'])
                        ->whereNumber('employee_information')->name('show');
                    Route::post('employee/{employee_information}', [Personnel201FilesControllerAdmin::class, 'store'])
                        ->whereNumber('employee_information')->name('store');
                    Route::post('{personnel_file}', [Personnel201FilesControllerAdmin::class, 'update'])
                        ->whereNumber('personnel_file')->name('update');
                    Route::get('{personnel_file}/download', [Personnel201FilesControllerAdmin::class, 'download'])
                        ->whereNumber('personnel_file')->name('download');
                    // Remove with reason (archive). Admin can also remove protected documents.
                    Route::delete('{personnel_file}', [Personnel201FilesControllerAdmin::class, 'destroy'])
                        ->whereNumber('personnel_file')->name('destroy');
                    // Permanent purge with a logged reason (admin only)
                    Route::delete('{personnel_file}/purge', [Personnel201FilesControllerAdmin::class, 'purge'])
                        ->whereNumber('personnel_file')->name('purge');
                });

            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            Route::get('employee-schedules/employees', [EmployeeScheduleControllerAdmin::class, 'employees']);
            Route::get('employee-schedules/roster', [EmployeeScheduleControllerAdmin::class, 'roster']);
            Route::get('employee-schedules/export', [EmployeeScheduleControllerAdmin::class, 'export']);

            Route::apiResource('employee-schedules', EmployeeScheduleControllerAdmin::class)
                ->parameters(['employee-schedules' => 'employee_schedule'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Employee profile page: one GET loads everything, one PUT per tab (logged override)
            Route::prefix('employees/{user}')
                ->whereNumber('user')
                ->name('employees.')
                ->group(function () {
                    Route::get('/', [EmployeeProfileControllerAdmin::class, 'show'])->name('show');
                    Route::put('/personal', [EmployeeProfileControllerAdmin::class, 'updatePersonal'])->name('personal.update');
                    Route::put('/employment', [EmployeeProfileControllerAdmin::class, 'updateEmployment'])->name('employment.update');
                    Route::put('/leave', [EmployeeProfileControllerAdmin::class, 'updateLeave'])->name('leave.update');
                    Route::put('/archive', [EmployeeProfileControllerAdmin::class, 'archive'])->name('archive');
                    Route::get('/audit-logs', [EmployeeProfileControllerAdmin::class, 'auditLogs'])->name('audit-logs');

                    // Biometrics tab: /admin/employees/{user}/biometrics
                    Route::get('/biometrics', [BiometricControllerAdmin::class, 'show'])->name('biometrics.show');
                    Route::post('/biometrics/fingerprint', [BiometricControllerAdmin::class, 'enrollFingerprint'])->name('biometrics.fingerprint');
                    Route::post('/biometrics/face', [BiometricControllerAdmin::class, 'enrollFace'])->name('biometrics.face');
                    Route::delete('/biometrics/{type}', [BiometricControllerAdmin::class, 'revoke'])
                        ->where('type', 'fingerprint|face')->name('biometrics.revoke');
                });

            // Announcements: admin manages all
            Route::apiResource('announcements', AnnouncementControllerAdmin::class)
                ->only(['index', 'store', 'show', 'update', 'destroy']);
        });

    /*
    |----------------------------------------------------------------------
    | HR only  ->  /hr/...   (HrMiddleware, alias "hr")
    |----------------------------------------------------------------------
    */
    Route::middleware(['hr', 'throttle:hr'])
        ->prefix('hr')
        ->name('hr.')
        ->group(function () {

            // Accounts: create, edit, view (Employee, Head, Payroll only; never Admin).
            // HR cannot archive accounts, so there is no destroy route.
            Route::apiResource('users', UsersControllerHr::class)
                ->only(['index', 'store', 'show', 'update']);

            // Attendance: logs, DTR by date range, and edits (remark required, logged)
            Route::get('attendance', [AttendanceControllerHr::class, 'index'])->name('attendance.index');
            Route::get('attendance/dtr', [AttendanceControllerHr::class, 'dtr'])->name('attendance.dtr');
            Route::get('attendance/employees', [AttendanceControllerHr::class, 'employees'])->name('attendance.employees');
            Route::put('attendance/{attendance}', [AttendanceControllerHr::class, 'update'])
                ->whereNumber('attendance')->name('attendance.update');

            // Leave: HR's OWN requests. Another HR user (Co-HR) or an admin override approves them.
            Route::apiResource('leave-requests', LeaveRequestControllerHr::class)
                ->parameters(['leave-requests' => 'leave_detail'])
                ->only(['index', 'store', 'show']);
            Route::put('leave-requests/{leave_detail}/cancel', [LeaveRequestControllerHr::class, 'cancel'])
                ->whereNumber('leave_detail')->name('leave-requests.cancel');

            // Leave: review everyone else's requests (never your own).
            // review-queue = pending requests filed by someone other than the logged-in HR.
            Route::get('leave-details/review-queue', [LeaveDetailsControllerHr::class, 'reviewQueue'])
                ->name('leave-details.review-queue');
            Route::apiResource('leave-details', LeaveDetailsControllerHr::class)
                ->parameters(['leave-details' => 'leave_detail'])
                ->only(['index', 'show']);
            Route::put('leave-details/{leave_detail}/approve', [LeaveDetailsControllerHr::class, 'approve'])
                ->whereNumber('leave_detail')->name('leave-details.approve');
            Route::put('leave-details/{leave_detail}/disapprove', [LeaveDetailsControllerHr::class, 'disapprove'])
                ->whereNumber('leave_detail')->name('leave-details.disapprove');
            Route::put('leave-details/{leave_detail}/void', [LeaveDetailsControllerHr::class, 'void'])
                ->whereNumber('leave_detail')->name('leave-details.void');

            // Overtime: same rules as leave. Own requests first, then the review routes.
            // Fixed paths must be registered BEFORE the resource.
            Route::get('overtime-details/mine', [OvertimeDetailsControllerHr::class, 'mine'])->name('overtime-details.mine');
            Route::get('overtime-details/review-queue', [OvertimeDetailsControllerHr::class, 'reviewQueue'])
                ->name('overtime-details.review-queue');
            Route::post('overtime-details', [OvertimeDetailsControllerHr::class, 'store'])->name('overtime-details.store');
            Route::apiResource('overtime-details', OvertimeDetailsControllerHr::class)
                ->parameters(['overtime-details' => 'overtime_detail'])
                ->only(['index', 'show']);
            Route::put('overtime-details/{overtime_detail}/cancel', [OvertimeDetailsControllerHr::class, 'cancel'])
                ->whereNumber('overtime_detail')->name('overtime-details.cancel');
            Route::put('overtime-details/{overtime_detail}/approve', [OvertimeDetailsControllerHr::class, 'approve'])
                ->whereNumber('overtime_detail')->name('overtime-details.approve');
            Route::put('overtime-details/{overtime_detail}/disapprove', [OvertimeDetailsControllerHr::class, 'disapprove'])
                ->whereNumber('overtime_detail')->name('overtime-details.disapprove');
            Route::put('overtime-details/{overtime_detail}/void', [OvertimeDetailsControllerHr::class, 'void'])
                ->whereNumber('overtime_detail')->name('overtime-details.void');

            // Scheduling: CRUD schedule templates
            Route::apiResource('schedules', ScheduleTemplateControllerHr::class)
                ->parameters(['schedules' => 'schedule_template'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Head schedule requests: view, approve, reject (remark required).
            // Only Approved schedules are official. HR's own schedule: admin override.
            Route::get('schedule-batches', [ScheduleBatchControllerHr::class, 'index'])->name('schedule-batches.index');
            Route::get('schedule-batches/{schedule_batch}', [ScheduleBatchControllerHr::class, 'show'])
                ->whereNumber('schedule_batch')->name('schedule-batches.show');
            Route::put('schedule-batches/{schedule_batch}/approve', [ScheduleBatchControllerHr::class, 'approve'])
                ->whereNumber('schedule_batch')->name('schedule-batches.approve');
            Route::put('schedule-batches/{schedule_batch}/reject', [ScheduleBatchControllerHr::class, 'reject'])
                ->whereNumber('schedule_batch')->name('schedule-batches.reject');

            // Employee schedules: create for own department / unit only.
            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            Route::get('employee-schedules/employees', [EmployeeScheduleControllerHr::class, 'employees']);
            Route::get('employee-schedules/roster', [EmployeeScheduleControllerHr::class, 'roster']);
            Route::get('employee-schedules/export', [EmployeeScheduleControllerHr::class, 'export']);

            Route::apiResource('employee-schedules', EmployeeScheduleControllerHr::class)
                ->parameters(['employee-schedules' => 'employee_schedule'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Employee 201 profile: create, view, update (audit logged), archive.
            // The audit log view hides admin activity.
            Route::prefix('employees/{user}')
                ->whereNumber('user')
                ->name('employees.')
                ->group(function () {
                    Route::get('/', [EmployeeProfileControllerHr::class, 'show'])->name('show');
                    Route::put('/personal', [EmployeeProfileControllerHr::class, 'updatePersonal'])->name('personal.update');
                    Route::put('/employment', [EmployeeProfileControllerHr::class, 'updateEmployment'])->name('employment.update');
                    Route::put('/leave', [EmployeeProfileControllerHr::class, 'updateLeave'])->name('leave.update');
                    Route::put('/archive', [EmployeeProfileControllerHr::class, 'archive'])->name('archive');
                    Route::get('/audit-logs', [EmployeeProfileControllerHr::class, 'auditLogs'])->name('audit-logs');

                    // Biometrics tab: /hr/employees/{user}/biometrics
                    Route::get('/biometrics', [BiometricControllerHr::class, 'show'])->name('biometrics.show');
                    Route::post('/biometrics/fingerprint', [BiometricControllerHr::class, 'enrollFingerprint'])->name('biometrics.fingerprint');
                    Route::post('/biometrics/face', [BiometricControllerHr::class, 'enrollFace'])->name('biometrics.face');
                    Route::delete('/biometrics/{type}', [BiometricControllerHr::class, 'revoke'])
                        ->where('type', 'fingerprint|face')->name('biometrics.revoke');
                });

            // Biometric Verify: who does this face / fingerprint belong to?
            Route::post('biometrics/identify/face', [BiometricControllerHr::class, 'identifyFace'])
                ->name('biometrics.identify.face');
            Route::post('biometrics/identify/fingerprint', [BiometricControllerHr::class, 'identifyFingerprint'])
                ->name('biometrics.identify.fingerprint');

            // Employee 201 documents: upload, view, replace, remove with reason.
            // Protected documents (contracts, TOR, NBI, medical) need admin: checked in
            // Personnel201FilePolicy, so HR gets a 403 when removing them.
            Route::prefix('personnel-201-files')
                ->name('personnel-201-files.')
                ->group(function () {
                    Route::get('/', [Personnel201FilesControllerHr::class, 'index'])->name('index');
                    Route::get('me', [Personnel201FilesControllerHr::class, 'mine'])->name('mine');
                    Route::get('employee/{employee_information}', [Personnel201FilesControllerHr::class, 'show'])
                        ->whereNumber('employee_information')->name('show');
                    Route::post('employee/{employee_information}', [Personnel201FilesControllerHr::class, 'store'])
                        ->whereNumber('employee_information')->name('store');
                    // Replace keeps the old file as version history (replaced_by_id)
                    Route::post('{personnel_file}', [Personnel201FilesControllerHr::class, 'update'])
                        ->whereNumber('personnel_file')->name('update');
                    Route::get('{personnel_file}/download', [Personnel201FilesControllerHr::class, 'download'])
                        ->whereNumber('personnel_file')->name('download');
                    Route::delete('{personnel_file}', [Personnel201FilesControllerHr::class, 'destroy'])
                        ->whereNumber('personnel_file')->name('destroy');
                });

            // Announcements: create, view, update own, delete own (AnnouncementPolicy checks ownership)
            Route::apiResource('announcements', AnnouncementControllerHr::class)
                ->only(['index', 'store', 'show', 'update', 'destroy']);
        });
});