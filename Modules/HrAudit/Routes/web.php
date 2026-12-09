<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\HrAudit\Http\Controllers\EngagementController;
use Modules\HrAudit\Http\Controllers\FieldworkController;
use Modules\HrAudit\Http\Controllers\FindingController;
use Modules\HrAudit\Http\Controllers\ObservationController;
use Modules\HrAudit\Http\Controllers\OverviewController;
use Modules\HrAudit\Http\Controllers\PlanController;
use Modules\HrAudit\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Human resource audit — ADR 0070, Modules/HrAudit/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks who the reader is to the audit
| (HrAuditAccess): staff of the audit unit holding an audit permission, or an
| institution's holder of the findings permissions inside its scope. The
| feature flag "hr_audit" (config/features.php, route prefix "hr-audit.")
| turns every route into a 404.
*/

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('hr-audit')->name('hr-audit.')
    ->group(function (): void {
        Route::get('/', [OverviewController::class, 'index'])->name('index');

        // Yearly plans.
        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
        Route::post('/plans', [PlanController::class, 'store'])->middleware('throttle:30,1')->name('plans.store');
        Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->whereUuid('plan')->name('plans.edit');
        Route::put('/plans/{plan}', [PlanController::class, 'update'])->whereUuid('plan')->middleware('throttle:30,1')->name('plans.update');
        Route::post('/plans/{plan}/approve', [PlanController::class, 'approve'])->whereUuid('plan')->middleware('throttle:30,1')->name('plans.approve');

        // Audits.
        Route::get('/engagements', [EngagementController::class, 'index'])->name('engagements.index');
        Route::get('/engagements/create', [EngagementController::class, 'create'])->name('engagements.create');
        Route::post('/engagements', [EngagementController::class, 'store'])->middleware('throttle:30,1')->name('engagements.store');
        Route::get('/engagements/{engagement}', [EngagementController::class, 'show'])->whereUuid('engagement')->name('engagements.show');
        Route::get('/engagements/{engagement}/edit', [EngagementController::class, 'edit'])->whereUuid('engagement')->name('engagements.edit');
        Route::put('/engagements/{engagement}', [EngagementController::class, 'update'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.update');
        Route::get('/engagements/{engagement}/report', [EngagementController::class, 'printable'])->whereUuid('engagement')->name('engagements.report');
        Route::get('/engagements/{engagement}/step/{action}', [EngagementController::class, 'action'])->whereUuid('engagement')
            ->whereIn('action', ['team', 'start', 'report', 'close', 'cancel'])->name('engagements.action');
        Route::post('/engagements/{engagement}/team', [EngagementController::class, 'team'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.team');
        Route::post('/engagements/{engagement}/start', [EngagementController::class, 'start'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.start');
        Route::post('/engagements/{engagement}/report', [EngagementController::class, 'report'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.report.store');
        Route::post('/engagements/{engagement}/close', [EngagementController::class, 'close'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.close');
        Route::post('/engagements/{engagement}/cancel', [EngagementController::class, 'cancel'])->whereUuid('engagement')->middleware('throttle:30,1')->name('engagements.cancel');

        // Field work: the checklist and the sample of records.
        Route::get('/checks/{check}', [FieldworkController::class, 'editCheck'])->whereUuid('check')->name('checks.edit');
        Route::put('/checks/{check}', [FieldworkController::class, 'updateCheck'])->whereUuid('check')->middleware('throttle:120,1')->name('checks.update');
        Route::post('/engagements/{engagement}/samples', [FieldworkController::class, 'drawSample'])->whereUuid('engagement')->middleware('throttle:20,1')->name('samples.draw');
        Route::get('/samples/{sample}', [FieldworkController::class, 'editSample'])->whereUuid('sample')->middleware('throttle:120,1')->name('samples.edit');
        Route::put('/samples/{sample}', [FieldworkController::class, 'updateSample'])->whereUuid('sample')->middleware('throttle:120,1')->name('samples.update');

        // Findings, for the auditors and for the institution.
        Route::get('/findings', [FindingController::class, 'index'])->name('findings.index');
        Route::get('/engagements/{engagement}/findings/create', [FindingController::class, 'create'])->whereUuid('engagement')->name('findings.create');
        Route::post('/engagements/{engagement}/findings', [FindingController::class, 'store'])->whereUuid('engagement')->middleware('throttle:60,1')->name('findings.store');
        Route::get('/findings/{finding}', [FindingController::class, 'show'])->whereUuid('finding')->name('findings.show');
        Route::get('/findings/{finding}/edit', [FindingController::class, 'edit'])->whereUuid('finding')->name('findings.edit');
        // POST, not PUT: the form carries files.
        Route::post('/findings/{finding}', [FindingController::class, 'update'])->whereUuid('finding')->middleware('throttle:60,1')->name('findings.update');
        Route::delete('/findings/{finding}', [FindingController::class, 'destroy'])->whereUuid('finding')->middleware('throttle:30,1')->name('findings.destroy');
        Route::get('/findings/{finding}/step/{action}', [FindingController::class, 'action'])->whereUuid('finding')
            ->whereIn('action', ['issue', 'respond', 'review', 'implement', 'verify', 'withdraw'])->name('findings.action');
        Route::post('/findings/{finding}/issue', [FindingController::class, 'issue'])->whereUuid('finding')->middleware('throttle:60,1')->name('findings.issue');
        Route::post('/findings/{finding}/respond', [FindingController::class, 'respond'])->whereUuid('finding')->middleware('throttle:30,1')->name('findings.respond');
        Route::post('/findings/{finding}/review', [FindingController::class, 'review'])->whereUuid('finding')->middleware('throttle:60,1')->name('findings.review');
        Route::post('/findings/{finding}/implement', [FindingController::class, 'implement'])->whereUuid('finding')->middleware('throttle:30,1')->name('findings.implement');
        Route::post('/findings/{finding}/verify', [FindingController::class, 'verify'])->whereUuid('finding')->middleware('throttle:60,1')->name('findings.verify');
        Route::post('/findings/{finding}/withdraw', [FindingController::class, 'withdraw'])->whereUuid('finding')->middleware('throttle:30,1')->name('findings.withdraw');
        Route::get('/attachments/{attachment}', [FindingController::class, 'attachment'])->whereUuid('attachment')->middleware('throttle:120,1')->name('attachments.view');

        // What the automatic checks noticed.
        Route::get('/observations', [ObservationController::class, 'index'])->name('observations.index');
        Route::post('/observations/run', [ObservationController::class, 'run'])->middleware('throttle:3,10')->name('observations.run');
        Route::get('/observations/{observation}', [ObservationController::class, 'show'])->whereUuid('observation')->name('observations.show');
        Route::post('/observations/{observation}/dismiss', [ObservationController::class, 'dismiss'])->whereUuid('observation')->middleware('throttle:120,1')->name('observations.dismiss');

        // Settings: the audit unit, the limits, the checks and the checklist.
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:30,1')->name('settings.update');
        Route::put('/settings/rules', [SettingsController::class, 'updateRules'])->middleware('throttle:30,1')->name('settings.rules.update');
        Route::get('/settings/units', [SettingsController::class, 'units'])->middleware('throttle:120,1')->name('settings.units');
        Route::get('/settings/checklist/create', [SettingsController::class, 'createItem'])->name('settings.checklist.create');
        Route::post('/settings/checklist', [SettingsController::class, 'storeItem'])->middleware('throttle:60,1')->name('settings.checklist.store');
        Route::get('/settings/checklist/{item}/edit', [SettingsController::class, 'editItem'])->whereUuid('item')->name('settings.checklist.edit');
        Route::put('/settings/checklist/{item}', [SettingsController::class, 'updateItem'])->whereUuid('item')->middleware('throttle:60,1')->name('settings.checklist.update');
    });
