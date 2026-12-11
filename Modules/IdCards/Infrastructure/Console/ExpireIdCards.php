<?php

declare(strict_types=1);

namespace Modules\IdCards\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\IdCards\Application\Services\CardExpiry;

/**
 * Nightly: cards past their valid-until date become Expired, and holders whose
 * card ends soon are reminded once (ADR 0074). Safe to run again: an expired
 * card is not expired twice and a reminder is sent once per card.
 */
class ExpireIdCards extends Command
{
    protected $signature = 'id-cards:expire';

    protected $description = 'Mark ID cards past their valid-until date as expired and remind holders whose card ends soon';

    public function handle(CardExpiry $expiry): int
    {
        $expired = $expiry->expireDue();
        $reminded = $expiry->remindUpcoming();

        $this->info("Expired: {$expired}. Reminded: {$reminded}.");

        return self::SUCCESS;
    }
}
