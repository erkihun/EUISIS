<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\Api\DevicePunchController;
use Modules\Attendance\Http\Controllers\Api\FaceCheckInController;
use Modules\Attendance\Http\Middleware\AuthenticateAttendanceDevice;

/*
|--------------------------------------------------------------------------
| Attendance device API — ADR 0062, Modules/Attendance/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider under the "api" group and the /api prefix.
| A device signs in with its own bearer credential (adev_…); the feature flag
| "attendance" turns every route into a 404.
*/

Route::middleware([AuthenticateAttendanceDevice::class, 'throttle:attendance-device'])
    ->prefix('v1/attendance')->name('api.attendance.')
    ->group(function (): void {
        Route::get('/device', [DevicePunchController::class, 'show'])->name('device');
        Route::post('/punches', [DevicePunchController::class, 'store'])->name('punches.store');

        // Check-in by face (ADR 0063 §8): only for devices registered with face_check, stored only after the face passed.
        Route::post('/face/challenge', [FaceCheckInController::class, 'challenge'])->name('face.challenge');
        Route::post('/face/check-ins', [FaceCheckInController::class, 'store'])->name('face.check-ins.store');
    });
