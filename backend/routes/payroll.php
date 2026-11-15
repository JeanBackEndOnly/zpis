<?php

use App\Http\Controllers\Admin\PayrollSettingsController;
use App\Http\Controllers\Head\ScheduleRequestController as ScheduleRequestControllerHead;
use App\Http\Controllers\Payroll\AccessController;
use App\Http\Controllers\Payroll\HolidaysController;
use App\Http\Controllers\Payroll\PayProfilesController;
use App\Http\Controllers\Payroll\PayrollTablesController;
use App\Support\Payroll\PayrollTableDefinitions;
use App\Http\Controllers\Payroll\PayrollPeriodsController;
use App\Http\Controllers\Payroll\AttendanceSummariesController;
use App\Http\Controllers\Payroll\PayrollAdjustmentsController;
use App\Http\Controllers\Payroll\PayrollDeductionsController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayrollPayslipsController;
use App\Http\Controllers\Payroll\PayrollReportsController;
use App\Http\Controllers\Payroll\PayrollDashboardController;
use App\Http\Controllers\Payroll\PayrollActivityLogController;
use App\Services\Payroll\PayrollReportService;
use App\Http\Controllers\Admin\PayrollApprovalsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PAYROLL only -> /api/payroll/...   (PayrollMiddleware, alias "payroll")
|--------------------------------------------------------------------------
| Registered in bootstrap/app.php under the /api prefix.
|
| Payroll staff are normal employees who also do payroll, so they ALSO use the
| employee routes (/employee/..., see EmployeeMiddleware), plus /leave-requests,
| /overtime-requests, /account and /notifications.
|
| Every payroll feature is added to this group in later steps:
|   P1 pay-profiles, P2 periods, P3 attendance-summaries, P4 adjustments / deductions,
|   P6 runs, P7 payslips, P10 reports, P11 dashboard, P12 activity-log ...
*/
Route::middleware(['auth:sanctum', 'payroll', 'throttle:payroll'])
    ->prefix('payroll')
    ->name('payroll.')
    ->group(function () {
        // F1: proves the signed-in user has payroll access (used by the frontend and tests)
        Route::get('access', AccessController::class)->name('access');

        // Scheduling > My Schedule Requests: a Payroll user who is assigned as head of a department /
        // unit section files schedule requests for HR to approve, the same way a Head does.
        // The controller is the Head's one: it checks the head assignment (ScheduleScope) and
        // ScheduleBatchPolicy lets a Payroll user create and edit only their OWN requests.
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

        // P11: Payroll Dashboard (current period, headcount, totals, items blocking the run, recent runs)
        Route::get('dashboard', [PayrollDashboardController::class, 'show'])->name('dashboard');

        // P12: Payroll Activity Log (payroll events by period, employee, user and action)
        Route::get('activity-log', [PayrollActivityLogController::class, 'index'])->name('activity-log.index');

        // P1: Pay Profiles and Rates (how each employee is paid; the salary is shown but never changed here)
        Route::get('pay-profiles', [PayProfilesController::class, 'index'])->name('pay-profiles.index');
        Route::get('pay-profiles/{employee}', [PayProfilesController::class, 'show'])
            ->whereNumber('employee')->name('pay-profiles.show');
        Route::put('pay-profiles/{employee}', [PayProfilesController::class, 'update'])
            ->whereNumber('employee')->name('pay-profiles.update');

                    // P4: Adjustments (one-time earnings, commissions, corrections) and Deductions and Loans
        Route::get('adjustments', [PayrollAdjustmentsController::class, 'index'])->name('adjustments.index');
        Route::post('adjustments', [PayrollAdjustmentsController::class, 'store'])->name('adjustments.store');
        Route::put('adjustments/{adjustment}', [PayrollAdjustmentsController::class, 'update'])
            ->whereNumber('adjustment')->name('adjustments.update');
        Route::post('adjustments/{adjustment}/cancel', [PayrollAdjustmentsController::class, 'cancel'])
            ->whereNumber('adjustment')->name('adjustments.cancel');
        Route::post('adjustments/{adjustment}/reverse', [PayrollAdjustmentsController::class, 'reverse'])
            ->whereNumber('adjustment')->name('adjustments.reverse');

        Route::get('deductions', [PayrollDeductionsController::class, 'index'])->name('deductions.index');
        Route::post('deductions', [PayrollDeductionsController::class, 'store'])->name('deductions.store');
        Route::get('deductions/{deduction}', [PayrollDeductionsController::class, 'show'])
            ->whereNumber('deduction')->name('deductions.show');
        Route::put('deductions/{deduction}', [PayrollDeductionsController::class, 'update'])
            ->whereNumber('deduction')->name('deductions.update');
        Route::post('deductions/{deduction}/pause', [PayrollDeductionsController::class, 'pause'])
            ->whereNumber('deduction')->name('deductions.pause');
        Route::post('deductions/{deduction}/resume', [PayrollDeductionsController::class, 'resume'])
            ->whereNumber('deduction')->name('deductions.resume');
        Route::post('deductions/{deduction}/cancel', [PayrollDeductionsController::class, 'cancel'])
            ->whereNumber('deduction')->name('deductions.cancel');

        // A2: Holidays (Payroll maintains the calendar together with Admin)
        Route::get('holidays', [HolidaysController::class, 'index'])->name('holidays.index');
        Route::post('holidays/copy', [HolidaysController::class, 'copy'])->name('holidays.copy');
        Route::post('holidays', [HolidaysController::class, 'store'])->name('holidays.store');
        Route::put('holidays/{holiday}', [HolidaysController::class, 'update'])
            ->whereNumber('holiday')->name('holidays.update');
        Route::delete('holidays/{holiday}', [HolidaysController::class, 'destroy'])
            ->whereNumber('holiday')->name('holidays.destroy');

        // P3: Attendance, leave and overtime processing of a period
        Route::get('payroll-periods/{payroll_period}/attendance', [AttendanceSummariesController::class, 'index'])
            ->whereNumber('payroll_period')->name('attendance-summaries.index');
        Route::get('payroll-periods/{payroll_period}/attendance/readiness', [AttendanceSummariesController::class, 'readiness'])
            ->whereNumber('payroll_period')->name('attendance-summaries.readiness');
        Route::post('payroll-periods/{payroll_period}/attendance/process', [AttendanceSummariesController::class, 'process'])
            ->whereNumber('payroll_period')->name('attendance-summaries.process');

        // A3: Rate and Contribution Tables, view only for Payroll (only the two GET routes exist here)
        Route::get('payroll-tables/coverage', [PayrollTablesController::class, 'coverage'])
            ->name('payroll-tables.coverage');
        Route::get('payroll-tables/{table}', [PayrollTablesController::class, 'index'])
            ->where('table', PayrollTableDefinitions::routePattern())->name('payroll-tables.index');

        // P2: Payroll Periods (create, generate a year, change dates, open, close)
        Route::get('payroll-periods', [PayrollPeriodsController::class, 'index'])->name('payroll-periods.index');
        Route::post('payroll-periods/generate', [PayrollPeriodsController::class, 'generate'])->name('payroll-periods.generate');
        Route::post('payroll-periods', [PayrollPeriodsController::class, 'store'])->name('payroll-periods.store');
        Route::get('payroll-periods/{payroll_period}', [PayrollPeriodsController::class, 'show'])
            ->whereNumber('payroll_period')->name('payroll-periods.show');
        Route::put('payroll-periods/{payroll_period}', [PayrollPeriodsController::class, 'update'])
            ->whereNumber('payroll_period')->name('payroll-periods.update');
        Route::post('payroll-periods/{payroll_period}/open', [PayrollPeriodsController::class, 'open'])
            ->whereNumber('payroll_period')->name('payroll-periods.open');
        Route::post('payroll-periods/{payroll_period}/close', [PayrollPeriodsController::class, 'close'])
            ->whereNumber('payroll_period')->name('payroll-periods.close');

        // P6: Payroll Run workspace (readiness, compute in the background, review, hold, submit, history)
        Route::get('payroll-runs', [PayrollRunController::class, 'history'])->name('payroll-runs.history');
        Route::get('payroll-periods/{payroll_period}/run', [PayrollRunController::class, 'overview'])
            ->whereNumber('payroll_period')->name('payroll-run.overview');
        Route::get('payroll-periods/{payroll_period}/run/readiness', [PayrollRunController::class, 'readiness'])
            ->whereNumber('payroll_period')->name('payroll-run.readiness');
        Route::get('payroll-periods/{payroll_period}/run/progress', [PayrollRunController::class, 'progress'])
            ->whereNumber('payroll_period')->name('payroll-run.progress');
        Route::post('payroll-periods/{payroll_period}/compute', [PayrollRunController::class, 'compute'])
            ->whereNumber('payroll_period')->name('payroll-run.compute');
        Route::put('payroll-periods/{payroll_period}/submit', [PayrollRunController::class, 'submit'])
            ->whereNumber('payroll_period')->name('payroll-run.submit');
        Route::get('details/{payroll_detail}', [PayrollRunController::class, 'breakdown'])
            ->whereNumber('payroll_detail')->name('payroll-run.breakdown');
        Route::put('details/{payroll_detail}/hold', [PayrollRunController::class, 'hold'])
            ->whereNumber('payroll_detail')->name('payroll-run.hold');

               
        // P7: Payslips (draft generation, preview, reprint and reissue; files only through a permission check)
        Route::get('payroll-periods/{payroll_period}/payslips', [PayrollPayslipsController::class, 'index'])
            ->whereNumber('payroll_period')->name('payslips.index');
        Route::post('payroll-periods/{payroll_period}/payslips/generate', [PayrollPayslipsController::class, 'generate'])
            ->whereNumber('payroll_period')->name('payslips.generate');
        Route::get('details/{payroll_detail}/payslip-preview', [PayrollPayslipsController::class, 'preview'])
            ->whereNumber('payroll_detail')->name('payslips.preview');
        Route::get('payslips/{payslip}/file', [PayrollPayslipsController::class, 'file'])
            ->whereNumber('payslip')->middleware('throttle:payslip-files')->name('payslips.file');
        Route::post('payslips/{payslip}/reprint', [PayrollPayslipsController::class, 'reprint'])
            ->whereNumber('payslip')->name('payslips.reprint');
        Route::post('payslips/{payslip}/reissue', [PayrollPayslipsController::class, 'reissue'])
            ->whereNumber('payslip')->name('payslips.reissue');

        // P10: Payroll Reports (read the saved results of approved / released periods; every export is logged)
        Route::get('reports/options', [PayrollReportsController::class, 'options'])->name('reports.options');
        Route::get('reports/{report}', [PayrollReportsController::class, 'show'])
            ->where('report', implode('|', PayrollReportService::keys()))->name('reports.show');
        Route::get('reports/{report}/export', [PayrollReportsController::class, 'export'])
            ->where('report', implode('|', PayrollReportService::keys()))
                ->middleware('throttle:payroll-exports')->name('reports.export');
    });

/*
|--------------------------------------------------------------------------
| ADMIN payroll screens -> /api/admin/...   (AdminMiddleware, alias "admin")
|--------------------------------------------------------------------------
| The payroll items Admin gets (Payroll Settings, Payroll Tables, Holidays, Approvals,
| Payroll Reports) live here, so the big admin route file stays as it is.
|   A1 payroll-settings, A2 holidays, A3 payroll tables, A4 approvals, A7 reports ...
*/
Route::middleware(['auth:sanctum', 'admin', 'throttle:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // A1: Payroll Settings (rules the computation reads, each change has an effective date and a reason)
        Route::get('payroll-settings', [PayrollSettingsController::class, 'index'])
            ->name('payroll-settings.index');
        Route::get('payroll-settings/{key}/history', [PayrollSettingsController::class, 'history'])
            ->where('key', '[a-z_]+')->name('payroll-settings.history');
        Route::put('payroll-settings/{key}', [PayrollSettingsController::class, 'update'])
            ->where('key', '[a-z_]+')->name('payroll-settings.update');

        // A2: Holidays (same controller as the Payroll group, the policy allows Admin and Payroll)
        Route::get('holidays', [HolidaysController::class, 'index'])->name('holidays.index');
        Route::post('holidays/copy', [HolidaysController::class, 'copy'])->name('holidays.copy');
        Route::post('holidays', [HolidaysController::class, 'store'])->name('holidays.store');
        Route::put('holidays/{holiday}', [HolidaysController::class, 'update'])
            ->whereNumber('holiday')->name('holidays.update');
        Route::delete('holidays/{holiday}', [HolidaysController::class, 'destroy'])
            ->whereNumber('holiday')->name('holidays.destroy');

        // A3: Payroll Tables (SSS, PhilHealth, Pag-IBIG, tax, pay multipliers, deduction and earning types)
        Route::get('payroll-tables/coverage', [PayrollTablesController::class, 'coverage'])
            ->name('payroll-tables.coverage');
        Route::get('payroll-tables/{table}', [PayrollTablesController::class, 'index'])
            ->where('table', PayrollTableDefinitions::routePattern())->name('payroll-tables.index');
        Route::post('payroll-tables/{table}', [PayrollTablesController::class, 'store'])
            ->where('table', PayrollTableDefinitions::routePattern())->name('payroll-tables.store');
        Route::put('payroll-tables/{table}/{id}', [PayrollTablesController::class, 'update'])
            ->where('table', PayrollTableDefinitions::routePattern())->whereNumber('id')->name('payroll-tables.update');
        Route::post('payroll-tables/{table}/{id}/retire', [PayrollTablesController::class, 'retire'])
            ->where('table', PayrollTableDefinitions::routePattern())->whereNumber('id')->name('payroll-tables.retire');
        Route::delete('payroll-tables/{table}/{id}', [PayrollTablesController::class, 'destroy'])
            ->where('table', PayrollTableDefinitions::routePattern())->whereNumber('id')->name('payroll-tables.destroy');

                // A4: Payroll Approvals (review, approve, reject, release, reopen)
        Route::get('payroll-approvals', [PayrollApprovalsController::class, 'index'])->name('payroll-approvals.index');
        Route::get('payroll-approvals/{payroll_period}', [PayrollApprovalsController::class, 'show'])
            ->whereNumber('payroll_period')->name('payroll-approvals.show');
        Route::post('payroll-approvals/{payroll_period}/approve', [PayrollApprovalsController::class, 'approve'])
            ->whereNumber('payroll_period')->name('payroll-approvals.approve');
        Route::post('payroll-approvals/{payroll_period}/reject', [PayrollApprovalsController::class, 'reject'])
            ->whereNumber('payroll_period')->name('payroll-approvals.reject');
        Route::post('payroll-approvals/{payroll_period}/release', [PayrollApprovalsController::class, 'release'])
            ->whereNumber('payroll_period')->name('payroll-approvals.release');
        Route::post('payroll-approvals/{payroll_period}/reopen', [PayrollApprovalsController::class, 'reopen'])
            ->whereNumber('payroll_period')->name('payroll-approvals.reopen');
        Route::get('payroll-results/{payroll_detail}', [PayrollApprovalsController::class, 'breakdown'])
            ->whereNumber('payroll_detail')->name('payroll-approvals.breakdown');

        // A7: Payroll Reports, read only (the same reports as Payroll; no edit or generate action; exports are logged)
        Route::get('reports/options', [PayrollReportsController::class, 'options'])->name('reports.options');
        Route::get('reports/{report}', [PayrollReportsController::class, 'show'])
            ->where('report', implode('|', PayrollReportService::keys()))->name('reports.show');
        Route::get('reports/{report}/export', [PayrollReportsController::class, 'export'])
            ->where('report', implode('|', PayrollReportService::keys()))
                ->middleware('throttle:payroll-exports')->name('reports.export');
        // The employee search of the "Payroll History" report (list only; Admin cannot change a pay profile)
        Route::get('pay-profiles', [PayProfilesController::class, 'index'])->name('pay-profiles.index');

        // P2: Payroll Periods (create, generate a year, change dates, open, close)
        Route::get('payroll-periods', [PayrollPeriodsController::class, 'index'])->name('payroll-periods.index');
        Route::post('payroll-periods/generate', [PayrollPeriodsController::class, 'generate'])->name('payroll-periods.generate');
        Route::post('payroll-periods', [PayrollPeriodsController::class, 'store'])->name('payroll-periods.store');
        Route::get('payroll-periods/{payroll_period}', [PayrollPeriodsController::class, 'show'])
            ->whereNumber('payroll_period')->name('payroll-periods.show');
        Route::put('payroll-periods/{payroll_period}', [PayrollPeriodsController::class, 'update'])
            ->whereNumber('payroll_period')->name('payroll-periods.update');
        Route::post('payroll-periods/{payroll_period}/open', [PayrollPeriodsController::class, 'open'])
            ->whereNumber('payroll_period')->name('payroll-periods.open');
        Route::post('payroll-periods/{payroll_period}/close', [PayrollPeriodsController::class, 'close'])
            ->whereNumber('payroll_period')->name('payroll-periods.close');

    });