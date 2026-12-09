<?php

declare(strict_types=1);

namespace Modules\Pay\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Pay\Application\Queries\EmployeePayLookupQuery;
use Modules\Pay\Application\Services\PayAccess;
use Modules\Pay\Application\Services\PaySettings;
use Modules\Pay\Application\Services\PlacementPayService;
use Modules\Pay\Contracts\EmployeePayLookup;
use Modules\Pay\Contracts\PlacementPay;

/**
 * Everything the application needs to know about pay and benefits (ADR 0054):
 * its public contract, its tables, routes and translations.
 */
final class PayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeePayLookup::class, EmployeePayLookupQuery::class);
        $this->app->bind(PlacementPay::class, PlacementPayService::class);
        // Per request or job: remembered rates and scope answers never leak between users.
        $this->app->scoped(PaySettings::class);
        $this->app->scoped(PayAccess::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'pay');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');
    }
}
