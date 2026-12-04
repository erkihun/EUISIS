<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Pay\Http\Controllers\Employee\MyPayController;
use Modules\Pay\Http\Controllers\EmployeePayController;
use Modules\Pay\Http\Controllers\ReportController;
use Modules\Pay\Http\Controllers\ScaleController;
use Modules\Pay\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Pay and benefits — ADR 0054, Modules/Pay/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks its permission, the record and the
| organization scope (PayAccess). The feature flag "pay" (config/features.php,
| route prefixes "pay." and "employee.pay.") turns every route into a 404.
*/

// My Portal > My pay. No route here accepts an employee id: the employee is always the user's own record.
Route::middleware(['auth', 'force.password', 'admin.access'])
    ->prefix('my-portal/pay')->name('employee.pay.')
    ->group(function (): void {
        Route::get('/', [MyPayController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('pay')->name('pay.')
    ->group(function (): void {
        // The employees of the institution and one employee's pay.
        Route::get('/', [EmployeePayController::class, 'index'])->name('employees.index');
        Route::get('/employees/{employee}', [EmployeePayController::class, 'show'])->whereUuid('employee')->name('employees.show');
        Route::post('/employees/{employee}/records', [EmployeePayController::class, 'storeRecord'])->whereUuid('employee')->middleware('throttle:60,1')->name('employees.records.store');
        Route::post('/employees/{employee}/allowances', [EmployeePayController::class, 'storeAllowance'])->whereUuid('employee')->middleware('throttle:60,1')->name('employees.allowances.store');
        Route::post('/employees/{employee}/allowances/{allowance}/end', [EmployeePayController::class, 'endAllowance'])->whereUuid('employee')->whereUuid('allowance')->middleware('throttle:60,1')->name('employees.allowances.end');

        // The salary scale and its versions: the list, a new scale's page, each scale's own page.
        Route::get('/scales', [ScaleController::class, 'index'])->name('scales.index');
        Route::get('/scales/create', [ScaleController::class, 'create'])->name('scales.create');
        Route::post('/scales', [ScaleController::class, 'store'])->name('scales.store');
        Route::post('/scales/generate', [ScaleController::class, 'generate'])->middleware('throttle:60,1')->name('scales.generate');
        Route::post('/scales/parse-table', [ScaleController::class, 'parseTable'])->middleware('throttle:60,1')->name('scales.parse');
        Route::get('/scales/{payScale}', [ScaleController::class, 'show'])->whereUuid('payScale')->name('scales.show');
        Route::put('/scales/{payScale}', [ScaleController::class, 'update'])->whereUuid('payScale')->name('scales.update');
        Route::put('/scales/{payScale}/steps', [ScaleController::class, 'saveSteps'])->whereUuid('payScale')->name('scales.steps.update');
        Route::post('/scales/{payScale}/activate', [ScaleController::class, 'activate'])->whereUuid('payScale')->name('scales.activate');

        Route::get('/reports', ReportController::class)->name('reports');

        // Allowance types and the rates.
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings/rates', [SettingsController::class, 'updateRates'])->name('settings.rates.update');
        Route::post('/settings/types', [SettingsController::class, 'storeType'])->name('settings.types.store');
        Route::put('/settings/types/{payAllowanceType}', [SettingsController::class, 'updateType'])->whereUuid('payAllowanceType')->name('settings.types.update');
    });
