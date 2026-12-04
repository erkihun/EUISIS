<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Positions\PositionLockService;
use Illuminate\Console\Command;

/**
 * The daily pass over the assignment lock (ADR 0055): vacant approved
 * positions are locked (also when an assignment ended outside the backbone),
 * expired openings lock again, filled positions carry no lock.
 */
final class SettlePositionLocks extends Command
{
    protected $signature = 'positions:settle-locks';

    protected $description = 'Lock vacant approved positions and expired openings; clear the lock on filled positions';

    public function handle(PositionLockService $locks): int
    {
        $count = $locks->settleAll();
        $this->info("Positions newly locked: {$count}");

        return self::SUCCESS;
    }
}
