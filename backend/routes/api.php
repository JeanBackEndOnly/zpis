<?php

// ---------------------------------------------------------------------------
// Admin controllers (suffix "Admin")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Admin\AccountEmploymentController as AccountEmploymentControllerAdmin;
use App\Http\Controllers\Admin\AnnouncementController as AnnouncementControllerAdmin;
use App\Http\Controllers\Admin\AttendanceController as AttendanceControllerAdmin;
use App\Http\Controllers\Admin\AttendanceOverrideController;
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
use App\Http\Controllers\Admin\ArchivedAccountsController as ArchivedAccountsControllerAdmin;
use App\Http\Controllers\Admin\AuditLogController as AuditLogControllerAdmin;
use App\Http\Controllers\Admin\DashboardController as DashboardControllerAdmin;

// ---------------------------------------------------------------------------
// HR controllers (suffix "Hr")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Hr\AccountEmploymentController as AccountEmploymentControllerHr;
use App\Http\Controllers\Hr\AnnouncementController as AnnouncementControllerHr;
use App\Http\Controllers\Hr\AttendanceController as AttendanceControllerHr;
use App\Http\Controllers\Hr\AuditLogController as AuditLogControllerHr;
use App\Http\Controllers\Hr\BiomentricController as BiometricControllerHr; // class name is spelled "Biomentric" in the project
use App\Http\Controllers\Hr\DashboardController as DashboardControllerHr;
use App\Http\Controllers\Hr\EmployeeProfileController as EmployeeProfileControllerHr;
use App\Http\Controllers\Hr\EmployeeScheduleController as EmployeeScheduleControllerHr;
use App\Http\Controllers\Hr\LeaveDetailsController as LeaveDetailsControllerHr;
use App\Http\Controllers\Hr\LeaveRequestController as LeaveRequestControllerHr;
use App\Http\Controllers\Hr\Personnel201FilesController as Personnel201FilesControllerHr;
use App\Http\Controllers\Hr\ScheduleBatchController as ScheduleBatchControllerHr;
use App\Http\Controllers\Hr\ScheduleTemplateController as ScheduleTemplateControllerHr;
use App\Http\Controllers\Hr\UsersController as UsersControllerHr;

// ---------------------------------------------------------------------------
// Head controllers (suffix "Head")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Head\DashboardController as DashboardControllerHead;
use App\Http\Controllers\Head\LeaveEndorsementController as LeaveEndorsementControllerHead;
use App\Http\Controllers\Head\OvertimeEndorsementController as OvertimeEndorsementControllerHead;
use App\Http\Controllers\Head\Personnel201FileController as Personnel201FileControllerHead;
use App\Http\Controllers\Head\ScheduleRequestController as ScheduleRequestControllerHead;

// ---------------------------------------------------------------------------
// Employee controllers (suffix "Employee")
// ---------------------------------------------------------------------------
use App\Http\Controllers\Employee\DashboardController as DashboardControllerEmployee;
use App\Http\Controllers\Employee\Personnel201FileController as Personnel201FileControllerEmployee;

// ---------------------------------------------------------------------------
// Shared / public controllers
// ---------------------------------------------------------------------------
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AttendanceKioskController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\OvertimeRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


// Public routes (strict limit to block brute-force login attempts)
Route::post('/login', [AuthenticationController::class, 'login'])
    ->middleware('throttle:login');

// Real time for the clock on the kiosk screen (public, read-only, no kiosk key needed)
Route::get('attendance/time', [AttendanceKioskController::class, 'time'])
    ->middleware('throttle:120,1')
    ->name('attendance.time');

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
        $user = $request->user();

        return array_merge($user->toArray(), ['full_name' => $user->full_name]);
    });

    // Account Settings (every role): own profile + change password
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('profile', [AccountController::class, 'show'])->name('profile.show');
        Route::put('profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::put('password', [AccountController::class, 'changePassword'])
            ->middleware('throttle:6,1')
            ->name('password.update');
    });

    // Employee self-service (every role, incl. Admin and HR): file and follow your own leave requests
    Route::apiResource('leave-requests', LeaveRequestController::class)
        ->parameters(['leave-requests' => 'leave_detail'])
        ->only(['index', 'store', 'show']);

    // Cancel instead of delete: pending -> cancelled, approved -> cancellation requested
    Route::put('leave-requests/{leave_detail}/cancel', [LeaveRequestController::class, 'cancel'])
        ->whereNumber('leave_detail')
        ->name('leave-requests.cancel');

    // Employee self-service (every role, incl. Admin and HR): file and follow your own overtime requests
    Route::apiResource('overtime-requests', OvertimeRequestController::class)
        ->parameters(['overtime-requests' => 'overtime_detail'])
        ->only(['index', 'store', 'show']);

    // Cancel instead of delete: only while the request is still pending
    Route::put('overtime-requests/{overtime_detail}/cancel', [OvertimeRequestController::class, 'cancel'])
        ->whereNumber('overtime_detail')
        ->name('overtime-requests.cancel');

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
        Route::get('attendance/overtime-summary', [AttendanceControllerAdmin::class, 'overtimeSummary'])->name('attendance.overtime-summary');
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

        // Overtime: Admin views all (read only). OvertimeDetailPolicy decides who may approve /
        // disapprove / void (HR only, never your own request). No hard delete.
        Route::apiResource('overtime-details', OvertimeDetailsControllerAdmin::class)
            ->parameters(['overtime-details' => 'overtime_detail'])
            ->only(['index', 'show']);

        Route::put('overtime-details/{overtime_detail}/approve', [OvertimeDetailsControllerAdmin::class, 'approve'])
            ->whereNumber('overtime_detail')->name('overtime-details.approve');
        Route::put('overtime-details/{overtime_detail}/disapprove', [OvertimeDetailsControllerAdmin::class, 'disapprove'])
            ->whereNumber('overtime_detail')->name('overtime-details.disapprove');
        Route::put('overtime-details/{overtime_detail}/void', [OvertimeDetailsControllerAdmin::class, 'void'])
            ->whereNumber('overtime_detail')->name('overtime-details.void');
    });

    /*
    |----------------------------------------------------------------------
    | ADMIN only  ->  /admin/...   (AdminMiddleware)
    |----------------------------------------------------------------------
    */
    Route::middleware(['admin', 'throttle:admin'])
        ->prefix('admin')
        ->group(function () {
            // H3: Admin changes attendance inside an approved payroll period, with a reason
            Route::put('attendance/{attendance}/override', [AttendanceOverrideController::class, 'update'])
                ->whereNumber('attendance')->name('attendance.override');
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

            // Schedule templates: admin can only view. HR creates, edits and deletes them.
            Route::apiResource('schedules', ScheduleTemplateControllerAdmin::class)
                ->parameters(['schedules' => 'schedule_template'])
                ->only(['index', 'show']);

            // Schedule batches: view all. Approve / reject is the admin override
            // for HR's own schedule (a different user must review it).
            Route::get('schedule-batches', [ScheduleBatchControllerAdmin::class, 'index'])->name('schedule-batches.index');
            Route::get('schedule-batches/{schedule_batch}', [ScheduleBatchControllerAdmin::class, 'show'])
                ->whereNumber('schedule_batch')->name('schedule-batches.show');
            Route::put('schedule-batches/{schedule_batch}/approve', [ScheduleBatchControllerAdmin::class, 'approve'])
                ->whereNumber('schedule_batch')->name('schedule-batches.approve');
            Route::put('schedule-batches/{schedule_batch}/reject', [ScheduleBatchControllerAdmin::class, 'reject'])
                ->whereNumber('schedule_batch')->name('schedule-batches.reject');

            // Schedule requests (admin who heads a department / unit section).
            // The admin does NOT assign schedules directly. Same flow as a Head: create a Draft,
            // assign the shifts, Submit to HR. HR approves or rejects (with a remark).
            // The controller is the Head's one: it checks the head assignment (ScheduleScope)
            // and ScheduleBatchPolicy lets an admin create and edit only their OWN requests.
            Route::get('schedule-requests/options', [ScheduleRequestControllerHead::class, 'options'])
                ->name('admin.schedule-requests.options');
            Route::get('schedule-requests', [ScheduleRequestControllerHead::class, 'index'])
                ->name('admin.schedule-requests.index');
            Route::post('schedule-requests', [ScheduleRequestControllerHead::class, 'store'])
                ->name('admin.schedule-requests.store');
            Route::get('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'show'])
                ->whereNumber('schedule_batch')->name('admin.schedule-requests.show');
            Route::put('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'update'])
                ->whereNumber('schedule_batch')->name('admin.schedule-requests.update');
            Route::put('schedule-requests/{schedule_batch}/entries', [ScheduleRequestControllerHead::class, 'saveEntries'])
                ->whereNumber('schedule_batch')->name('admin.schedule-requests.entries');
            Route::put('schedule-requests/{schedule_batch}/submit', [ScheduleRequestControllerHead::class, 'submit'])
                ->whereNumber('schedule_batch')->name('admin.schedule-requests.submit');
            Route::delete('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'destroy'])
                ->whereNumber('schedule_batch')->name('admin.schedule-requests.destroy');

            // Dashboard: Systems Summary
            Route::get('dashboard', [DashboardControllerAdmin::class, 'summary'])->name('dashboard');

            // User Logs / Audit Log: every user's activity
            Route::get('audit-logs', [AuditLogControllerAdmin::class, 'index'])->name('audit-logs.index');

            // Archived accounts: list and restore
            Route::get('archived-users', [ArchivedAccountsControllerAdmin::class, 'index'])->name('archived-users.index');
            Route::put('archived-users/{user}/restore', [ArchivedAccountsControllerAdmin::class, 'restore'])
                ->whereNumber('user')->withTrashed()->name('archived-users.restore');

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
                    // Replace keeps the old file as version history
                    Route::post('{personnel_file}', [Personnel201FilesControllerAdmin::class, 'update'])
                        ->whereNumber('personnel_file')->name('update');
                    // withTrashed: removed documents and old versions can still be downloaded
                    Route::get('{personnel_file}/download', [Personnel201FilesControllerAdmin::class, 'download'])
                        ->whereNumber('personnel_file')->withTrashed()->name('download');
                    // Remove with reason (archive). Admin can also remove protected documents.
                    Route::delete('{personnel_file}', [Personnel201FilesControllerAdmin::class, 'destroy'])
                        ->whereNumber('personnel_file')->name('destroy');
                    // Permanent purge with a logged reason (admin only, works on removed documents)
                    Route::delete('{personnel_file}/purge', [Personnel201FilesControllerAdmin::class, 'purge'])
                        ->whereNumber('personnel_file')->withTrashed()->name('purge');
                });

            // My Schedule: the admin's own official schedule (Approved schedules only).
            // Same logic as HR's, the controller only reads the logged-in user.
            Route::get('my-schedule', [EmployeeScheduleControllerHr::class, 'mine'])->name('admin.my-schedule');

            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            Route::get('employee-schedules/employees', [EmployeeScheduleControllerAdmin::class, 'employees']);
            Route::get('employee-schedules/roster', [EmployeeScheduleControllerAdmin::class, 'roster']);
            Route::get('employee-schedules/export', [EmployeeScheduleControllerAdmin::class, 'export']);

            // View only: an admin does not assign schedules directly (see schedule-requests above)
            Route::apiResource('employee-schedules', EmployeeScheduleControllerAdmin::class)
                ->parameters(['employee-schedules' => 'employee_schedule'])
                ->only(['index', 'show']);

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

            // Account Settings > Employment Details: admin edits their OWN government IDs and address
            Route::get('account/employment', [AccountEmploymentControllerAdmin::class, 'show'])->name('admin.account.employment.show');
            Route::put('account/employment', [AccountEmploymentControllerAdmin::class, 'update'])->name('admin.account.employment.update');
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

            // Dashboard: Systems Summary for HR
            Route::get('dashboard', [DashboardControllerHr::class, 'summary'])->name('dashboard');

            // Accounts: create, edit, view (Employee, Head, Payroll only; never Admin).
            // HR cannot archive accounts, so there is no destroy route.
            Route::apiResource('users', UsersControllerHr::class)
                ->only(['index', 'store', 'show', 'update']);

            // Attendance: logs, DTR by date range, and edits (remark required, logged)
            Route::get('attendance', [AttendanceControllerHr::class, 'index'])->name('attendance.index');
            Route::get('attendance/dtr', [AttendanceControllerHr::class, 'dtr'])->name('attendance.dtr');
            Route::get('attendance/overtime-summary', [AttendanceControllerHr::class, 'overtimeSummary'])->name('attendance.overtime-summary');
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

            // Overtime: HR files their own through POST /overtime-requests and reviews everyone
            // else's through /admin/overtime-details (approve / disapprove / void), like leave.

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

            // My Schedule: HR's own official schedule (Approved schedules only)
            Route::get('my-schedule', [EmployeeScheduleControllerHr::class, 'mine'])->name('my-schedule');

            // Employee schedules: create for own department / unit only.
            // Fixed paths must be registered BEFORE the resource, otherwise
            // "roster" / "employees" / "export" are treated as {employee_schedule} ids
            Route::get('employee-schedules/employees', [EmployeeScheduleControllerHr::class, 'employees']);
            Route::get('employee-schedules/roster', [EmployeeScheduleControllerHr::class, 'roster']);
            Route::get('employee-schedules/export', [EmployeeScheduleControllerHr::class, 'export']);

            Route::apiResource('employee-schedules', EmployeeScheduleControllerHr::class)
                ->parameters(['employee-schedules' => 'employee_schedule'])
                ->only(['index', 'store', 'show', 'update', 'destroy']);

            // Employee profile of EVERY role (Admin and HR included): list, view, update (audit logged), archive.
            // The audit log view hides admin activity.
            Route::get('employees', [EmployeeProfileControllerHr::class, 'index'])->name('employees.index'); // <-- NEW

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
            // HR manages every Employee / Head / Payroll 201 file (and their own), never the
            // admin's. Checked in Personnel201FilePolicy.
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

            // User Logs: every user's activity except admin activity
            Route::get('audit-logs', [AuditLogControllerHr::class, 'index'])->name('audit-logs.index');

            // Account Settings > Employment Details: HR edits their OWN government IDs and address
            Route::get('account/employment', [AccountEmploymentControllerHr::class, 'show'])->name('account.employment.show');
            Route::put('account/employment', [AccountEmploymentControllerHr::class, 'update'])->name('account.employment.update');
        });

    /*
    |----------------------------------------------------------------------
    | HEAD only  ->  /head/...   (HeadMiddleware, alias "head")
    | A Head files and cancels their OWN leave / overtime through /leave-requests and
    | /overtime-requests (shared, above).
    |----------------------------------------------------------------------
    */
    Route::middleware(['head', 'throttle:head'])
        ->prefix('head')
        ->name('head.')
        ->group(function () {

            // Dashboard: Account Summary (the Head's own summary + what waits for an endorsement)
            Route::get('dashboard', [DashboardControllerHead::class, 'summary'])->name('dashboard');

            // Leave > Endorse (optional): requests of the department / unit this Head heads.
            // Endorsing is a recommendation only. HR still approves or disapproves.
            Route::get('leave-endorsements', [LeaveEndorsementControllerHead::class, 'index'])
                ->name('leave-endorsements.index');
            Route::get('leave-endorsements/{leave_detail}', [LeaveEndorsementControllerHead::class, 'show'])
                ->whereNumber('leave_detail')->name('leave-endorsements.show');
            Route::put('leave-endorsements/{leave_detail}/endorse', [LeaveEndorsementControllerHead::class, 'endorse'])
                ->whereNumber('leave_detail')->name('leave-endorsements.endorse');

            // Overtime > Endorse (optional): requests of the department / unit this Head heads.
            // Endorsing is a recommendation only. HR still approves or disapproves.
            Route::get('overtime-endorsements', [OvertimeEndorsementControllerHead::class, 'index'])
                ->name('overtime-endorsements.index');
            Route::get('overtime-endorsements/{overtime_detail}', [OvertimeEndorsementControllerHead::class, 'show'])
                ->whereNumber('overtime_detail')->name('overtime-endorsements.show');
            Route::put('overtime-endorsements/{overtime_detail}/endorse', [OvertimeEndorsementControllerHead::class, 'endorse'])
                ->whereNumber('overtime_detail')->name('overtime-endorsements.endorse');

            // Scheduling > Schedule Requests: a Head creates, edits and submits schedules for the
            // department / unit section they head. HR approves or rejects (with a remark).
            Route::get('schedule-requests/options', [ScheduleRequestControllerHead::class, 'options'])
                ->name('schedule-requests.options');
            Route::get('schedule-requests', [ScheduleRequestControllerHead::class, 'index'])
                ->name('schedule-requests.index');
            Route::post('schedule-requests', [ScheduleRequestControllerHead::class, 'store'])
                ->name('schedule-requests.store');
            Route::get('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'show'])
                ->whereNumber('schedule_batch')->name('schedule-requests.show');
            Route::put('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'update'])
                ->whereNumber('schedule_batch')->name('schedule-requests.update');
            Route::put('schedule-requests/{schedule_batch}/entries', [ScheduleRequestControllerHead::class, 'saveEntries'])
                ->whereNumber('schedule_batch')->name('schedule-requests.entries');
            Route::put('schedule-requests/{schedule_batch}/submit', [ScheduleRequestControllerHead::class, 'submit'])
                ->whereNumber('schedule_batch')->name('schedule-requests.submit');
            Route::delete('schedule-requests/{schedule_batch}', [ScheduleRequestControllerHead::class, 'destroy'])
                ->whereNumber('schedule_batch')->name('schedule-requests.destroy');

            // Scheduling > My Schedule: the Head's own approved schedule (view only)
            Route::get('my-schedule', [EmployeeScheduleControllerHr::class, 'mine'])
                ->name('my-schedule');

            // Manage 201 Files > My 201 File: the Head's OWN documents.
            // A Head can add any document and view / download them. Replace, edit and remove only
            // work for certification, training certificates, TOR / diploma and medical certificate
            // (Personnel201FilePolicy). Contracts and government IDs / NBI need HR.
            Route::get('personnel-201-file', [Personnel201FileControllerHead::class, 'show'])
                ->name('personnel-201-file.show');
            Route::post('personnel-201-file', [Personnel201FileControllerHead::class, 'store'])
                ->name('personnel-201-file.store');
            Route::get('personnel-201-file/{personnel_file}/download', [Personnel201FileControllerHead::class, 'download'])
                ->whereNumber('personnel_file')->name('personnel-201-file.download');
            // Replace keeps the old file as version history (POST because PHP does not read multipart on PUT)
            Route::post('personnel-201-file/{personnel_file}', [Personnel201FileControllerHead::class, 'replace'])
                ->whereNumber('personnel_file')->name('personnel-201-file.replace');
            Route::delete('personnel-201-file/{personnel_file}', [Personnel201FileControllerHead::class, 'destroy'])
                ->whereNumber('personnel_file')->name('personnel-201-file.destroy');

            // Manage Announcement: a Head creates and views announcements and updates / deletes
            // only their OWN (AnnouncementPolicy checks ownership). Same logic as HR, so the
            // HR controller is reused: it only reads the logged-in user and the policy.
            Route::apiResource('announcements', AnnouncementControllerHr::class)
                ->only(['index', 'store', 'show', 'update', 'destroy']);
        });

    /*
    |----------------------------------------------------------------------
    | EMPLOYEE only  ->  /employee/...   (EmployeeMiddleware, alias "employee")
    | An Employee files and cancels their OWN leave / overtime through /leave-requests and
    | /overtime-requests (shared, above).
    |----------------------------------------------------------------------
    */
    Route::middleware(['employee', 'throttle:employee'])
        ->prefix('employee')
        ->name('employee.')
        ->group(function () {

            // Dashboard: Account Summary (the Employee's own attendance, leave and overtime)
            Route::get('dashboard', [DashboardControllerEmployee::class, 'summary'])->name('dashboard');

            // View Schedule > My Schedule: the Employee's own approved schedule (view only).
            // Same logic as HR / Head, the controller only reads the logged-in user.
            Route::get('my-schedule', [EmployeeScheduleControllerHr::class, 'mine'])
                ->name('my-schedule');

            // Manage 201 Files > My 201 File: the Employee's OWN record. The contact number,
            // address and emergency contact can be edited. Documents: add any, view / download,
            // and replace / edit / remove only certification, training certificates, TOR / diploma
            // and medical certificate (Personnel201FilePolicy). Contracts and government IDs need HR.
            Route::get('personnel-201-file', [Personnel201FileControllerEmployee::class, 'show'])
                ->name('personnel-201-file.show');
            Route::put('personnel-201-file', [Personnel201FileControllerEmployee::class, 'update'])
                ->name('personnel-201-file.update');
            Route::post('personnel-201-file', [Personnel201FileControllerEmployee::class, 'store'])
                ->name('personnel-201-file.store');
            Route::get('personnel-201-file/{personnel_file}/download', [Personnel201FileControllerEmployee::class, 'download'])
                ->whereNumber('personnel_file')->name('personnel-201-file.download');
            // Replace keeps the old file as version history (POST because PHP does not read multipart on PUT)
            Route::post('personnel-201-file/{personnel_file}', [Personnel201FileControllerEmployee::class, 'replace'])
                ->whereNumber('personnel_file')->name('personnel-201-file.replace');
            Route::delete('personnel-201-file/{personnel_file}', [Personnel201FileControllerEmployee::class, 'destroy'])
                ->whereNumber('personnel_file')->name('personnel-201-file.destroy');
        });
});