<?php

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