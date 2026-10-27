<?php

use App\Http\Controllers\Admin\PayrollSettingsController;
use App\Http\Controllers\Payroll\AccessController;
use App\Http\Controllers\Payroll\HolidaysController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PAYROLL only  ->  /api/payroll/...   (PayrollMiddleware, alias "payroll")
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

        // A2: Holidays (Payroll maintains the calendar together with Admin)
        Route::get('holidays', [HolidaysController::class, 'index'])->name('holidays.index');
        Route::post('holidays/copy', [HolidaysController::class, 'copy'])->name('holidays.copy');
        Route::post('holidays', [HolidaysController::class, 'store'])->name('holidays.store');
        Route::put('holidays/{holiday}', [HolidaysController::class, 'update'])
            ->whereNumber('holiday')->name('holidays.update');
        Route::delete('holidays/{holiday}', [HolidaysController::class, 'destroy'])
            ->whereNumber('holiday')->name('holidays.destroy');
    });

/*
|--------------------------------------------------------------------------
| ADMIN payroll screens  ->  /api/admin/...   (AdminMiddleware, alias "admin")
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
    });