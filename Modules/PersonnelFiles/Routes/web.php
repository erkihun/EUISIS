<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PersonnelFiles\Http\Controllers\ArchiveController;
use Modules\PersonnelFiles\Http\Controllers\DocumentController;
use Modules\PersonnelFiles\Http\Controllers\FileController;
use Modules\PersonnelFiles\Http\Controllers\MovementController;
use Modules\PersonnelFiles\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Personnel files — ADR 0059, Modules/PersonnelFiles/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks its permission, the file's custodian
| and the organization scope (PersonnelFileAccess). The feature flag
| "personnel_files" (config/features.php, route prefix "personnel-files.")
| turns every route into a 404.
*/

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('personnel-files')->name('personnel-files.')
    ->group(function (): void {
        Route::get('/', [FileController::class, 'index'])->name('index');
        Route::post('/open-missing', [FileController::class, 'openMissing'])->middleware('throttle:6,1')->name('open-missing');
        Route::post('/employees/{employee}/open', [FileController::class, 'open'])->whereUuid('employee')->middleware('throttle:60,1')->name('open');

        // Files of people who left before the system existed (the central unit).
        Route::get('/archive/create', [ArchiveController::class, 'create'])->name('archive.create');
        Route::post('/archive', [ArchiveController::class, 'store'])->middleware('throttle:60,1')->name('archive.store');

        // The paper on its way between institutions.
        Route::get('/movements', [MovementController::class, 'index'])->name('movements.index');
        Route::get('/movements/{movement}/receive', [MovementController::class, 'editReceive'])->whereUuid('movement')->name('movements.receive.edit');
        Route::post('/movements/{movement}/receive', [MovementController::class, 'receive'])->whereUuid('movement')->middleware('throttle:60,1')->name('movements.receive');
        Route::post('/movements/{movement}/cancel', [MovementController::class, 'cancel'])->whereUuid('movement')->middleware('throttle:60,1')->name('movements.cancel');

        // Settings: the central institution and the document types.
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:30,1')->name('settings.update');
        Route::get('/settings/units', [SettingsController::class, 'units'])->middleware('throttle:120,1')->name('settings.units');
        Route::put('/settings/rules', [SettingsController::class, 'updateRules'])->middleware('throttle:30,1')->name('settings.rules.update');
        Route::get('/settings/types/create', [SettingsController::class, 'createType'])->name('settings.types.create');
        Route::post('/settings/types', [SettingsController::class, 'storeType'])->middleware('throttle:60,1')->name('settings.types.store');
        Route::get('/settings/types/{documentType}/edit', [SettingsController::class, 'editType'])->whereUuid('documentType')->name('settings.types.edit');
        Route::put('/settings/types/{documentType}', [SettingsController::class, 'updateType'])->whereUuid('documentType')->middleware('throttle:60,1')->name('settings.types.update');
        Route::delete('/settings/types/{documentType}', [SettingsController::class, 'destroyType'])->whereUuid('documentType')->middleware('throttle:30,1')->name('settings.types.destroy');

        // Documents.
        Route::get('/documents/{document}', [DocumentController::class, 'view'])->whereUuid('document')->middleware('throttle:120,1')->name('documents.view');
        Route::get('/documents/{document}/replace', [DocumentController::class, 'editReplace'])->whereUuid('document')->name('documents.replace.edit');
        Route::post('/documents/{document}/replace', [DocumentController::class, 'replace'])->whereUuid('document')->middleware('throttle:30,1')->name('documents.replace');
        Route::post('/documents/{document}/remove', [DocumentController::class, 'remove'])->whereUuid('document')->middleware('throttle:60,1')->name('documents.remove');

        // One file.
        Route::get('/{personnelFile}', [FileController::class, 'show'])->whereUuid('personnelFile')->name('show');
        Route::get('/{personnelFile}/details', [FileController::class, 'editDetails'])->whereUuid('personnelFile')->name('details.edit');
        Route::put('/{personnelFile}/details', [FileController::class, 'updateDetails'])->whereUuid('personnelFile')->middleware('throttle:60,1')->name('details.update');
        Route::get('/{personnelFile}/documents/create', [DocumentController::class, 'create'])->whereUuid('personnelFile')->name('documents.create');
        Route::post('/{personnelFile}/documents', [DocumentController::class, 'store'])->whereUuid('personnelFile')->middleware('throttle:30,1')->name('documents.store');
        Route::get('/{personnelFile}/send', [MovementController::class, 'editSend'])->whereUuid('personnelFile')->name('send.edit');
        Route::post('/{personnelFile}/send', [MovementController::class, 'send'])->whereUuid('personnelFile')->middleware('throttle:60,1')->name('send');
        Route::get('/{personnelFile}/close', [MovementController::class, 'editClose'])->whereUuid('personnelFile')->name('close.edit');
        Route::post('/{personnelFile}/close', [MovementController::class, 'close'])->whereUuid('personnelFile')->middleware('throttle:60,1')->name('close');
        Route::get('/{personnelFile}/send-to-archive', [MovementController::class, 'editSendToArchive'])->whereUuid('personnelFile')->name('send-to-archive.edit');
        Route::post('/{personnelFile}/send-to-archive', [MovementController::class, 'sendToArchive'])->whereUuid('personnelFile')->middleware('throttle:60,1')->name('send-to-archive');
    });
