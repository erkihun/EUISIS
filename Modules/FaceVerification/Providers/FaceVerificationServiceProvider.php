<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Application\Services\ChallengeIssuer;
use Modules\FaceVerification\Application\Services\FaceSettings;
use Modules\FaceVerification\Application\Services\FaceVerificationService;
use Modules\FaceVerification\Application\Services\TemplateVault;
use Modules\FaceVerification\Contracts\FaceVerifier;
use Modules\FaceVerification\Infrastructure\Console\PruneFaceDataCommand;
use Modules\FaceVerification\Infrastructure\Engine\HttpFaceEngine;

/**
 * Employee face verification (ADR 0063): consent, enrolment, one-to-one checks
 * with a head-turn challenge, the check log and the city-wide settings.
 * Publishes Contracts\FaceVerifier; Attendance's face kiosk is its first user.
 */
final class FaceVerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/face_verification.php', 'face_verification');

        $this->app->bind(FaceEngine::class, static fn ($app): FaceEngine => new HttpFaceEngine(
            $app->make(Http::class),
            (string) config('face_verification.engine.url'),
            config('face_verification.engine.key') !== null ? (string) config('face_verification.engine.key') : null,
            max(2, (int) config('face_verification.engine.timeout', 10)),
        ));
        $this->app->bind(TemplateVault::class, static fn (): TemplateVault => new TemplateVault(
            config('face_verification.template_key') !== null ? (string) config('face_verification.template_key') : null,
        ));
        $this->app->bind(ChallengeIssuer::class, static fn ($app): ChallengeIssuer => new ChallengeIssuer(
            $app->make(Cache::class),
            max(30, (int) config('face_verification.challenge_ttl_seconds', 90)),
        ));
        // Per request or job: the settings row is read once and never leaks a stale copy into a worker.
        $this->app->scoped(FaceSettings::class);
        $this->app->bind(FaceVerifier::class, FaceVerificationService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'face-verification');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneFaceDataCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('face-verification:prune')->dailyAt('01:10')->timezone('Africa/Addis_Ababa')->withoutOverlapping()->onOneServer();
        });
    }
}
