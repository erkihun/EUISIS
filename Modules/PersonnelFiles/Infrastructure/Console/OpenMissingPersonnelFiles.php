<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Infrastructure\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\PersonnelFiles\Application\Services\PersonnelFileService;

/**
 * Go-live helper: opens a personnel file for every employee who has none, in
 * the scope of the named records officer (whose name the audit trail
 * carries). The page's button does the same 300 at a time.
 */
final class OpenMissingPersonnelFiles extends Command
{
    protected $signature = 'personnel-files:open-missing {--as= : email of the records officer the files are opened for}';

    protected $description = 'Open a personnel file for every employee in the officer\'s scope who has none';

    public function handle(PersonnelFileService $files): int
    {
        $email = (string) $this->option('as');
        $actor = $email !== '' ? User::query()->where('email', $email)->first() : null;
        if ($actor === null) {
            $this->error('Give --as=<email> of an existing user who may open personnel files.');

            return self::FAILURE;
        }
        if (! $actor->can('personnel_files.manage')) {
            $this->error("{$email} may not open personnel files (personnel_files.manage).");

            return self::FAILURE;
        }

        $opened = $files->openMissing($actor);
        $this->info("{$opened} personnel files opened as {$email}.");

        return self::SUCCESS;
    }
}
