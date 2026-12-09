<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Providers;

use App\Support\NotificationPresenter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\KnowledgeSharing\Application\Notifications\KnowledgeSharingNotification;
use Modules\KnowledgeSharing\Application\Services\KnowledgeAccess;
use Modules\KnowledgeSharing\Infrastructure\Console\RemindKnowledgeReviewers;

/**
 * Knowledge sharing (ADR 0068): employees and institutions share what they
 * know; the central institution reviews it; what it approves is read across
 * the city. Registers the module's tables, routes, translations, notice
 * renderer and the daily reminder to the reviewers.
 */
final class KnowledgeSharingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request or job: answers never leak between users.
        $this->app->scoped(KnowledgeAccess::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'knowledge_sharing');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        NotificationPresenter::registerRenderer('knowledge_sharing', KnowledgeSharingNotification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RemindKnowledgeReviewers::class]);
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            // 2:00 in the morning by the Ethiopian clock, as the working day starts.
            $schedule->command('knowledge-sharing:remind-reviewers')->dailyAt('08:00')->timezone('Africa/Addis_Ababa')->withoutOverlapping()->onOneServer();
        });
    }
}
