<?php

declare(strict_types=1);

namespace Modules\HrAudit\Infrastructure\Console;

use App\Support\Features;
use Illuminate\Console\Command;
use Modules\HrAudit\Application\Services\ObservationService;

/**
 * Runs the automatic checks of the human resource audit over the records
 * (ADR 0070). Scheduled every night; safe to run by hand at any time.
 */
class RunHrAuditChecks extends Command
{
    protected $signature = 'hr-audit:run-checks';

    protected $description = 'Run the automatic checks of the human resource audit and refresh their observations';

    public function handle(ObservationService $observations): int
    {
        if (! Features::enabled('hr_audit')) {
            $this->line('The human resource audit is switched off (FEATURE_HR_AUDIT).');

            return self::SUCCESS;
        }
        $summary = $observations->run();
        $this->table(['Check', 'State', 'Seen', 'New', 'Reopened', 'Resolved'], array_map(
            static fn (string $code, array $row): array => [$code, $row['state'], $row['seen'], $row['new'], $row['reopened'], $row['resolved']],
            array_keys($summary), $summary,
        ));

        // A failed check is a failed run: the scheduler's failure hook and the operator must see it.
        return in_array('failed', array_column($summary, 'state'), true) ? self::FAILURE : self::SUCCESS;
    }
}
