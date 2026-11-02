<?php

use App\Http\Controllers\Hr\PayslipsController as PayslipsControllerHr;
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
        Route::get('{payslip}/file', [MyPayslipsController::class, 'file'])->whereNumber('payslip')->name('file');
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
        Route::get('options', [PayslipsControllerHr::class, 'options'])->name('options');
        Route::get('/', [PayslipsControllerHr::class, 'index'])->name('index');
        Route::get('{payslip}', [PayslipsControllerHr::class, 'show'])->whereNumber('payslip')->name('show');
        Route::get('{payslip}/file', [PayslipsControllerHr::class, 'file'])->whereNumber('payslip')->name('file');
    });