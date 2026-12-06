<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\PersonnelFiles\Application\Queries\EmployeePersonnelFileQuery;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Contracts\EmployeePersonnelFiles;
use Modules\PersonnelFiles\Infrastructure\Console\OpenMissingPersonnelFiles;

/**
 * Personnel files (ADR 0059): one file per person for life, the scanned
 * documents, the paper's movements between institutions and the central
 * archive. Registers the module's tables, routes, translations and contract.
 */
final class PersonnelFilesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request or job: scope answers and the settings never leak between users.
        $this->app->scoped(PersonnelFileAccess::class);
        $this->app->bind(EmployeePersonnelFiles::class, EmployeePersonnelFileQuery::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Lang', 'personnel_files');
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([OpenMissingPersonnelFiles::class]);
        }
    }
}
