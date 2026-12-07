<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\FaceVerification\Http\Controllers\AttemptController;
use Modules\FaceVerification\Http\Controllers\EnrollmentController;
use Modules\FaceVerification\Http\Controllers\MyFaceController;
use Modules\FaceVerification\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Face verification — ADR 0063, Modules/FaceVerification/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Every action
| re-checks its permission, the employee and the organization scope
| (FaceAccess). The feature flag "face_verification" (config/features.php,
| route prefixes "face-verification." and "employee.face.") turns every route
| into a 404. Capture routes are throttled: each one runs the face engine.
*/

// My Portal > My face verification. No route here accepts an employee id: it is always the user's own record.
Route::middleware(['auth', 'force.password', 'admin.access'])
    ->prefix('my-portal/face')->name('employee.face.')
    ->controller(MyFaceController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/consent', 'consent')->middleware('throttle:10,1')->name('consent');
        Route::post('/withdraw', 'withdraw')->middleware('throttle:10,1')->name('withdraw');
        Route::post('/challenge', 'challenge')->middleware('throttle:20,1')->name('challenge');
        Route::post('/enroll', 'enroll')->middleware('throttle:10,1')->name('enroll');
        Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
    });

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('face-verification')->name('face-verification.')
    ->group(function (): void {
        Route::get('/', [EnrollmentController::class, 'index'])->name('index');
        Route::get('/employees/{employee}', [EnrollmentController::class, 'show'])->whereUuid('employee')->name('employees.show');
        Route::post('/employees/{employee}/consent', [EnrollmentController::class, 'consent'])->whereUuid('employee')->middleware('throttle:30,1')->name('employees.consent');
        Route::post('/employees/{employee}/challenge', [EnrollmentController::class, 'challenge'])->whereUuid('employee')->middleware('throttle:30,1')->name('employees.challenge');
        Route::post('/employees/{employee}/enroll', [EnrollmentController::class, 'enroll'])->whereUuid('employee')->middleware('throttle:20,1')->name('employees.enroll');
        Route::delete('/employees/{employee}/enrollment', [EnrollmentController::class, 'destroy'])->whereUuid('employee')->middleware('throttle:30,1')->name('employees.enrollment.destroy');

        Route::get('/attempts', [AttemptController::class, 'index'])->name('attempts.index');

        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:30,1')->name('settings.update');
    });
