<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\KnowledgeSharing\Http\Controllers\LibraryController;
use Modules\KnowledgeSharing\Http\Controllers\MyKnowledgeController;
use Modules\KnowledgeSharing\Http\Controllers\ReviewController;
use Modules\KnowledgeSharing\Http\Controllers\SettingsController;

/*
|--------------------------------------------------------------------------
| Knowledge sharing — ADR 0068, Modules/KnowledgeSharing/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks its permission and the record
| (KnowledgeAccess). The feature flag "knowledge_sharing" (config/features.php,
| route prefix "knowledge-sharing.") turns every route into a 404.
*/

// Reading and sharing are for every employee, so they ask what My Portal asks.
Route::middleware(['auth', 'force.password', 'admin.access'])
    ->prefix('knowledge-sharing')->name('knowledge-sharing.')
    ->group(function (): void {
        Route::get('/', [LibraryController::class, 'index'])->name('index');
        Route::get('/items/{item}', [LibraryController::class, 'show'])->whereUuid('item')->name('show');
        Route::post('/items/{item}/helpful', [LibraryController::class, 'helpful'])->whereUuid('item')->middleware('throttle:60,1')->name('helpful');
        Route::post('/items/{item}/report', [LibraryController::class, 'report'])->whereUuid('item')->middleware('throttle:10,1')->name('report');
        Route::get('/attachments/{attachment}', [LibraryController::class, 'attachment'])->whereUuid('attachment')->middleware('throttle:60,1')->name('attachment');

        // My shared knowledge. Every action works on the user's own items only.
        Route::get('/mine', [MyKnowledgeController::class, 'index'])->name('mine.index');
        Route::get('/mine/create', [MyKnowledgeController::class, 'create'])->name('mine.create');
        Route::post('/mine', [MyKnowledgeController::class, 'store'])->middleware('throttle:20,1')->name('mine.store');
        Route::get('/mine/{item}/edit', [MyKnowledgeController::class, 'edit'])->whereUuid('item')->name('mine.edit');
        // POST, not PUT: the form may carry files.
        Route::post('/mine/{item}', [MyKnowledgeController::class, 'update'])->whereUuid('item')->middleware('throttle:30,1')->name('mine.update');
        Route::post('/mine/{item}/withdraw', [MyKnowledgeController::class, 'withdraw'])->whereUuid('item')->middleware('throttle:30,1')->name('mine.withdraw');
        Route::delete('/mine/{item}', [MyKnowledgeController::class, 'destroy'])->whereUuid('item')->middleware('throttle:30,1')->name('mine.destroy');
    });

// The central institution's work.
Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('knowledge-sharing')->name('knowledge-sharing.')
    ->group(function (): void {
        Route::get('/review', [ReviewController::class, 'index'])->name('review.index');
        Route::get('/review/{revision}', [ReviewController::class, 'show'])->whereUuid('revision')->name('review.show');
        Route::post('/review/{revision}/approve', [ReviewController::class, 'approve'])->whereUuid('revision')->middleware('throttle:60,1')->name('review.approve');
        Route::post('/review/{revision}/return', [ReviewController::class, 'sendBack'])->whereUuid('revision')->middleware('throttle:60,1')->name('review.return');
        Route::post('/review/{revision}/reject', [ReviewController::class, 'reject'])->whereUuid('revision')->middleware('throttle:60,1')->name('review.reject');

        Route::post('/items/{item}/remove', [ReviewController::class, 'remove'])->whereUuid('item')->middleware('throttle:60,1')->name('remove');
        Route::post('/items/{item}/restore', [ReviewController::class, 'restore'])->whereUuid('item')->middleware('throttle:60,1')->name('restore');
        Route::post('/reports/{report}/resolve', [ReviewController::class, 'resolveReport'])->whereUuid('report')->middleware('throttle:60,1')->name('reports.resolve');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:30,1')->name('settings.update');
        Route::post('/settings/categories', [SettingsController::class, 'storeCategory'])->middleware('throttle:30,1')->name('settings.categories.store');
        Route::put('/settings/categories/{category}', [SettingsController::class, 'updateCategory'])->whereUuid('category')->middleware('throttle:30,1')->name('settings.categories.update');
    });
