<?php

declare(strict_types=1);

namespace Modules\Performance\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Performance\Application\Services\AgreementActualsSync;
use Modules\Performance\Application\Services\EpmsSettings;

/**
 * Nightly re-measurement of open agreements from approved daily activity and
 * system sources, so scores never rest on figures nobody pressed Sync for.
 * Idempotent: each run replaces the same rows.
 */
class SyncPerformanceActuals extends Command
{
    protected $signature = 'performance:sync-actuals';

    protected $description = 'Re-measure open performance agreements from daily activity and system sources';

    public function handle(AgreementActualsSync $sync, EpmsSettings $settings): int
    {
        if (! $settings->enabled()) {
            $this->info('Performance management is switched off; nothing synced.');

            return self::SUCCESS;
        }

        $result = $sync->syncOpenAgreements();

        $this->info(sprintf('Performance actuals synced: %d agreements, %d items.', $result['agreements'], $result['items']));

        return self::SUCCESS;
    }
}
