<?php

declare(strict_types=1);

namespace Modules\Attendance\Providers;

use App\Support\NotificationPresenter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Attendance\Application\Notifications\AttendanceNotification;
use Modules\Attendance\Application\Queries\EmployeeAttendanceQuery;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Contracts\EmployeeAttendance;
use Modules\Attendance\Http\Middleware\AuthenticateAttendanceDevice;
use Modules\Attendance\Infrastructure\Console\CloseAttendanceDaysCommand;

/**
 * Employee attendance (ADR 0062): devices, check-ins, the calculated day,
 * corrections, the report and the settings per institution. Registers the
 * module's tables, routes, device API, translations, command and schedule.
 */
final class AttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeeAttendance::class, EmployeeAttendanceQuery::class);
        // Per request or job: remembered scope answers never leak between users.
        $this->app->scoped(AttendanceAccess::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'attendance');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../Routes/api.php');

        // A device posts in batches; a burst after an outage is a few hundred requests at most.
        RateLimiter::for('attendance-device', static function (Request $request): Limit {
            $device = $request->attributes->get(AuthenticateAttendanceDevice::ATTRIBUTE);

            return Limit::perMinute(120)->by('attendance-device:'.($device?->id ?? $request->ip()));
        });

        NotificationPresenter::registerRenderer('attendance', AttendanceNotification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CloseAttendanceDaysCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            // After midnight in Addis Ababa: yesterday's absences, and the correction window recalculated.
            $schedule->command('attendance:close-day')->dailyAt('00:40')->timezone('Africa/Addis_Ababa')->withoutOverlapping()->onOneServer();
        });
    }
}
