<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Training\Http\Controllers\CollectedNeedController;
use Modules\Training\Http\Controllers\Employee\MyTrainingController;
use Modules\Training\Http\Controllers\NeedController;
use Modules\Training\Http\Controllers\ProgramController;
use Modules\Training\Http\Controllers\ReportController;
use Modules\Training\Http\Controllers\RoundController;
use Modules\Training\Http\Controllers\SessionController;
use Modules\Training\Http\Controllers\TopicController;

/*
|--------------------------------------------------------------------------
| Training — ADR 0069, Modules/Training/README.md
|--------------------------------------------------------------------------
| Loaded by the module's provider inside the "web" group. Route middleware
| authenticates; every action re-checks its permission and the organization
| scope (TrainingAccess). The feature flag "training" (config/features.php,
| route prefixes "training." and "employee.training.") turns every route
| into a 404.
*/

// My Portal > My trainings. No route here accepts an employee id.
Route::middleware(['auth', 'force.password', 'admin.access'])
    ->prefix('my-portal/training')->name('employee.training.')
    ->controller(MyTrainingController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{participant}/evaluation', 'evaluate')->whereUuid('participant')->middleware('throttle:20,1')->name('evaluate');
    });

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])
    ->prefix('training')->name('training.')
    ->group(function (): void {
        // The training unit: needs rounds and the decision on every need.
        Route::get('/rounds', [RoundController::class, 'index'])->name('rounds.index');
        Route::get('/rounds/create', [RoundController::class, 'create'])->name('rounds.create');
        Route::post('/rounds', [RoundController::class, 'store'])->middleware('throttle:30,1')->name('rounds.store');
        Route::get('/rounds/{round}', [RoundController::class, 'show'])->whereUuid('round')->name('rounds.show');
        Route::get('/rounds/{round}/edit', [RoundController::class, 'edit'])->whereUuid('round')->name('rounds.edit');
        Route::put('/rounds/{round}', [RoundController::class, 'update'])->whereUuid('round')->middleware('throttle:30,1')->name('rounds.update');
        Route::post('/rounds/{round}/open', [RoundController::class, 'open'])->whereUuid('round')->middleware('throttle:10,1')->name('rounds.open');
        Route::post('/rounds/{round}/close', [RoundController::class, 'close'])->whereUuid('round')->middleware('throttle:10,1')->name('rounds.close');
        Route::post('/rounds/{round}/decide', [RoundController::class, 'decide'])->whereUuid('round')->middleware('throttle:60,1')->name('rounds.decide');

        // What the institutions sent in a round, counted by training topic.
        Route::get('/collected-needs', [CollectedNeedController::class, 'index'])->name('collected.index');

        // The list of training subjects offered on the needs collection form.
        Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
        Route::get('/topics/create', [TopicController::class, 'create'])->name('topics.create');
        Route::post('/topics', [TopicController::class, 'store'])->middleware('throttle:60,1')->name('topics.store');
        Route::get('/topics/{topic}/edit', [TopicController::class, 'edit'])->whereUuid('topic')->name('topics.edit');
        Route::put('/topics/{topic}', [TopicController::class, 'update'])->whereUuid('topic')->middleware('throttle:60,1')->name('topics.update');
        Route::post('/topics/{topic}/toggle', [TopicController::class, 'toggle'])->whereUuid('topic')->middleware('throttle:60,1')->name('topics.toggle');

        // An institution's HR officer: the institution's needs in a round.
        Route::get('/needs', [NeedController::class, 'index'])->name('needs.index');
        Route::get('/needs/{round}', [NeedController::class, 'round'])->whereUuid('round')->name('needs.round');
        Route::get('/needs/{round}/create', [NeedController::class, 'create'])->whereUuid('round')->name('needs.create');
        Route::post('/needs/{round}', [NeedController::class, 'store'])->whereUuid('round')->middleware('throttle:60,1')->name('needs.store');
        Route::post('/needs/{round}/submit', [NeedController::class, 'submit'])->whereUuid('round')->middleware('throttle:10,1')->name('needs.submit');
        Route::get('/needs/items/{need}/edit', [NeedController::class, 'edit'])->whereUuid('need')->name('needs.edit');
        Route::put('/needs/items/{need}', [NeedController::class, 'update'])->whereUuid('need')->middleware('throttle:60,1')->name('needs.update');
        Route::delete('/needs/items/{need}', [NeedController::class, 'destroy'])->whereUuid('need')->middleware('throttle:60,1')->name('needs.destroy');

        // The yearly plan.
        Route::get('/programs', [ProgramController::class, 'index'])->name('programs.index');
        Route::get('/programs/create', [ProgramController::class, 'create'])->name('programs.create');
        Route::post('/programs', [ProgramController::class, 'store'])->middleware('throttle:30,1')->name('programs.store');
        Route::get('/programs/{program}', [ProgramController::class, 'show'])->whereUuid('program')->name('programs.show');
        Route::get('/programs/{program}/edit', [ProgramController::class, 'edit'])->whereUuid('program')->name('programs.edit');
        Route::put('/programs/{program}', [ProgramController::class, 'update'])->whereUuid('program')->middleware('throttle:30,1')->name('programs.update');
        Route::post('/programs/{program}/cancel', [ProgramController::class, 'cancel'])->whereUuid('program')->middleware('throttle:10,1')->name('programs.cancel');

        // Sessions and their participants.
        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::get('/programs/{program}/sessions/create', [SessionController::class, 'create'])->whereUuid('program')->name('sessions.create');
        Route::post('/programs/{program}/sessions', [SessionController::class, 'store'])->whereUuid('program')->middleware('throttle:30,1')->name('sessions.store');
        Route::get('/sessions/{session}', [SessionController::class, 'show'])->whereUuid('session')->name('sessions.show');
        Route::get('/sessions/{session}/edit', [SessionController::class, 'edit'])->whereUuid('session')->name('sessions.edit');
        Route::put('/sessions/{session}', [SessionController::class, 'update'])->whereUuid('session')->middleware('throttle:30,1')->name('sessions.update');
        Route::post('/sessions/{session}/cancel', [SessionController::class, 'cancel'])->whereUuid('session')->middleware('throttle:10,1')->name('sessions.cancel');
        Route::post('/sessions/{session}/complete', [SessionController::class, 'complete'])->whereUuid('session')->middleware('throttle:10,1')->name('sessions.complete');
        Route::post('/sessions/{session}/participants', [SessionController::class, 'nominate'])->whereUuid('session')->middleware('throttle:120,1')->name('sessions.nominate');
        Route::post('/participants/{participant}/confirm', [SessionController::class, 'confirm'])->whereUuid('participant')->middleware('throttle:120,1')->name('participants.confirm');
        Route::delete('/participants/{participant}', [SessionController::class, 'remove'])->whereUuid('participant')->middleware('throttle:120,1')->name('participants.remove');

        // The figures.
        Route::get('/report', [ReportController::class, 'index'])->name('report');
    });
