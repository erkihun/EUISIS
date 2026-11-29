<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Employees\RefreshDuplicateFlagsAction;
use Illuminate\Console\Command;

class RefreshEmployeeDuplicateFlagsCommand extends Command
{
    protected $signature = 'employees:refresh-duplicate-flags';

    protected $description = 'Resolve duplicate warnings whose records no longer match (corrected phone, name, birth date or number)';

    public function handle(RefreshDuplicateFlagsAction $refresh): int
    {
        $resolved = $refresh->all();

        $this->info("Resolved {$resolved} duplicate warnings that no longer match.");

        return self::SUCCESS;
    }
}
