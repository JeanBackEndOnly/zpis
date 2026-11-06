<?php

use App\Http\Controllers\Hr\PayslipsController as AllPayslipsController; // shared by HR, Admin and Payroll
use App\Http\Controllers\MyPayslipsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| My Payslip (step E1), every signed-in role -> /api/my-payslips
|--------------------------------------------------------------------------
| One screen for Employee, Head, HR, Admin and Payroll. Each person only gets their own payslips and only
| after the period is released (checked in MyPayslipService::canOpen). Files are never public links.
*/
Route::middleware(['auth:sanctum', 'throttle:api'])
    ->prefix('my-payslips')
    ->name('my-payslips.')
    ->group(function () {
        Route::get('/', [MyPayslipsController::class, 'index'])->name('index');
        Route::get('{payslip}', [MyPayslipsController::class, 'show'])->whereNumber('payslip')->name('show');
        Route::get('{payslip}/file', [MyPayslipsController::class, 'file'])->whereNumber('payslip')->middleware('throttle:payslip-files')->name('file');
    });

/*
|--------------------------------------------------------------------------
| All Payslips for HR (step H2) -> /api/hr/payslips
|--------------------------------------------------------------------------
| HR searches any employee's RELEASED payslip (drafts stay with Payroll and Admin, enforced by PayslipPolicy).
| Open, download and print. Every view is logged with who opened whose payslip.
*/
Route::middleware(['auth:sanctum', 'hr', 'throttle:hr'])
    ->prefix('hr/payslips')
    ->name('hr.payslips.')
    ->group(function () {
        Route::get('options', [AllPayslipsController::class, 'options'])->name('options');
        Route::get('/', [AllPayslipsController::class, 'index'])->name('index');
        Route::get('{payslip}', [AllPayslipsController::class, 'show'])->whereNumber('payslip')->name('show');
        Route::get('{payslip}/file', [AllPayslipsController::class, 'file'])->whereNumber('payslip')->middleware('throttle:payslip-files')->name('file');
    });

/*
|--------------------------------------------------------------------------
| All Payslips for Admin (step A6) -> /api/admin/payslips
|--------------------------------------------------------------------------
| Admin searches any employee's payslip, released AND draft (PayslipPolicy). Open, download and print.
| Every view is logged with who opened whose payslip. Admin cannot generate, reprint or reissue.
*/
Route::middleware(['auth:sanctum', 'admin', 'throttle:admin'])
    ->prefix('admin/payslips')
    ->name('admin.payslips.')
    ->group(function () {
        Route::get('options', [AllPayslipsController::class, 'options'])->name('options');
        Route::get('/', [AllPayslipsController::class, 'index'])->name('index');
        Route::get('{payslip}', [AllPayslipsController::class, 'show'])->whereNumber('payslip')->name('show');
        Route::get('{payslip}/file', [AllPayslipsController::class, 'file'])->whereNumber('payslip')->middleware('throttle:payslip-files')->name('file');
    });

/*
|--------------------------------------------------------------------------
| All Payslips for Payroll (step P9) -> /api/payroll/payslips
|--------------------------------------------------------------------------
| Payroll searches any employee's payslip, released AND draft. The PDF, the batch generate and the reprint
| already exist from step P7 in routes/payroll.php (they are not repeated here):
|   GET  /api/payroll/payslips/{payslip}/file                              open, print, ?download=1
|   POST /api/payroll/payslips/{payslip}/reprint                           the same file again, logged
|   POST /api/payroll/payroll-periods/{payroll_period}/payslips/generate   batch generate the drafts of a period
*/
Route::middleware(['auth:sanctum', 'payroll', 'throttle:payroll'])
    ->prefix('payroll/payslips')
    ->name('payroll.all-payslips.')
    ->group(function () {
        Route::get('options', [AllPayslipsController::class, 'options'])->name('options');
        Route::get('/', [AllPayslipsController::class, 'index'])->name('index');
        Route::get('{payslip}', [AllPayslipsController::class, 'show'])->whereNumber('payslip')->name('show');
    });