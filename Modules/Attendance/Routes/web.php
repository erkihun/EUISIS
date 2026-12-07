<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\CorrectionController;
use Modules\Attendance\Http\Controllers\DayController;
use Modules\Attendance\Http\Controllers\DeviceController;
use Modules\Attendance\Http\Controllers\Employee\MyAttendanceController;
use Modules\Attendance\Http\Controllers\FaceKioskController;
use Modules\Attendance\Http\Controllers\KioskController;
use Modules\Attendance\Http\Controllers\ReportController;
use Modules\Attendance\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Attendance — ADR 0062, Modules/Attendance/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks its permission, the employee and the
| organization scope (AttendanceAccess). The feature flag "attendance"
| (config/features.php, route prefixes "attendance." and
| "employee.attendance.") turns every route into a 404.
*/

// The QR kiosk: a tablet that is a registered device. No sign-in: the page
// carries no data and talks only to the device API with the device's own key.
Route::get('/attendance/kiosk', KioskController::class)->middleware('throttle:30,1')->name('attendance.kiosk');
// The face kiosk (ADR 0063 §8): the same, for a tablet registered with face_check.
Route::get('/attendance/face-kiosk', FaceKioskController::class)->middleware('throttle:30,1')->name('attendance.face-kiosk');

// My Portal > My attendance. No route here accepts an employee id: it is always the user's own days.
Route::middleware(['auth', 'force.password', 'admin.access'])
    ->prefix('my-portal/attendance')->name('employee.attendance.')
    ->controller(MyAttendanceController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/corrections', 'store')->middleware('throttle:10,1')->name('corrections.store');
        Route::post('/corrections/{correction}/cancel', 'cancel')->whereUuid('correction')->middleware('throttle:30,1')->name('corrections.cancel');
    });

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('attendance')->name('attendance.')
    ->group(function (): void {
        // The daily register, and one employee's days.
        Route::get('/', [DayController::class, 'index'])->name('index');
        Route::get('/employees/{employee}', [DayController::class, 'show'])->whereUuid('employee')->name('employees.show');
        Route::post('/employees/{employee}/corrections', [DayController::class, 'record'])->whereUuid('employee')->middleware('throttle:60,1')->name('employees.record');

        // Corrections waiting for a decision.
        Route::get('/corrections', [CorrectionController::class, 'index'])->name('corrections.index');
        Route::post('/corrections/{correction}/approve', [CorrectionController::class, 'approve'])->whereUuid('correction')->middleware('throttle:60,1')->name('corrections.approve');
        Route::post('/corrections/{correction}/reject', [CorrectionController::class, 'reject'])->whereUuid('correction')->middleware('throttle:60,1')->name('corrections.reject');

        // The report and its export.
        Route::get('/report', [ReportController::class, 'index'])->name('report');
        Route::get('/report/export', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('report.export');

        // Devices.
        Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
        Route::get('/devices/create', [DeviceController::class, 'create'])->name('devices.create');
        Route::post('/devices', [DeviceController::class, 'store'])->middleware('throttle:30,1')->name('devices.store');
        Route::get('/devices/{device}', [DeviceController::class, 'show'])->whereUuid('device')->name('devices.show');
        Route::get('/devices/{device}/edit', [DeviceController::class, 'edit'])->whereUuid('device')->name('devices.edit');
        Route::put('/devices/{device}', [DeviceController::class, 'update'])->whereUuid('device')->middleware('throttle:30,1')->name('devices.update');
        Route::post('/devices/{device}/rotate', [DeviceController::class, 'rotate'])->whereUuid('device')->middleware('throttle:10,1')->name('devices.rotate');
        Route::post('/devices/{device}/active', [DeviceController::class, 'setActive'])->whereUuid('device')->middleware('throttle:30,1')->name('devices.active');
        Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->whereUuid('device')->middleware('throttle:10,1')->name('devices.revoke');

        // Settings: the city-wide rules, and an institution's own where its work practice differs.
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::get('/settings/city/edit', [SettingsController::class, 'editCity'])->name('settings.city.edit');
        Route::put('/settings/city', [SettingsController::class, 'updateCity'])->middleware('throttle:30,1')->name('settings.city.update');
        Route::get('/settings/{organization}/edit', [SettingsController::class, 'edit'])->whereUuid('organization')->name('settings.edit');
        Route::put('/settings/{organization}', [SettingsController::class, 'update'])->whereUuid('organization')->middleware('throttle:30,1')->name('settings.update');
        Route::delete('/settings/{organization}', [SettingsController::class, 'destroy'])->whereUuid('organization')->middleware('throttle:30,1')->name('settings.destroy');
    });
