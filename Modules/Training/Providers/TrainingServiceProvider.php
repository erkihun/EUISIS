<?php

declare(strict_types=1);

namespace Modules\Training\Providers;

use App\Support\NotificationPresenter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Training\Application\Notifications\TrainingNotification;
use Modules\Training\Application\Queries\EmployeeTrainingHistoryQuery;
use Modules\Training\Contracts\EmployeeTrainingHistory;

/**
 * Training (ADR 0069): the city's training unit collects the training needs
 * of the institutions, plans the year and gives the training. Registers the
 * module's tables, routes, translations and notices.
 */
final class TrainingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeeTrainingHistory::class, EmployeeTrainingHistoryQuery::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'training');

        // Models are bound by the controllers' type hints only: a global {program} or {participant}
        // binding would reach into the routes of other modules.
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        NotificationPresenter::registerRenderer('training', TrainingNotification::class);
    }
}
