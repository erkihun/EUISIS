<?php

declare(strict_types=1);

namespace Modules\HrAudit\Providers;

use App\Support\NotificationPresenter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\HrAudit\Application\Notifications\HrAuditNotification;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Infrastructure\Console\FollowUpHrAuditFindings;
use Modules\HrAudit\Infrastructure\Console\RunHrAuditChecks;

/**
 * Human resource audit (ADR 0070): the audit unit of the structure audits the
 * personnel work of the institutions — plans, audits, checklist, samples,
 * findings and their follow-up — beside automatic checks over the records.
 * Registers the module's tables, routes, translations, notices and schedule.
 */
final class HrAuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request or job: who is staff of the audit unit and the settings never leak between users.
        $this->app->scoped(HrAuditAccess::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'hr_audit');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        NotificationPresenter::registerRenderer('hr_audit', HrAuditNotification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RunHrAuditChecks::class, FollowUpHrAuditFindings::class]);
        }

        // The checks at night, when nobody is editing records; the reminders in the morning.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('hr-audit:run-checks')->dailyAt('02:30')->timezone('Africa/Addis_Ababa')->withoutOverlapping()->onOneServer();
            $schedule->command('hr-audit:follow-up')->dailyAt('08:15')->timezone('Africa/Addis_Ababa')->withoutOverlapping()->onOneServer();
        });
    }
}
