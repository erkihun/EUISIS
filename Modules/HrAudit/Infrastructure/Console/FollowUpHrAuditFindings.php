<?php

declare(strict_types=1);

namespace Modules\HrAudit\Infrastructure\Console;

use App\Support\Features;
use Illuminate\Console\Command;
use Modules\HrAudit\Application\Services\FollowUpService;

/**
 * Reminds institutions of audit findings that are late and escalates those
 * late past the limit (ADR 0070). Scheduled every morning; safe to run again.
 */
class FollowUpHrAuditFindings extends Command
{
    protected $signature = 'hr-audit:follow-up';

    protected $description = 'Remind institutions of late audit findings and escalate those past the limit';

    public function handle(FollowUpService $followUp): int
    {
        if (! Features::enabled('hr_audit')) {
            $this->line('The human resource audit is switched off (FEATURE_HR_AUDIT).');

            return self::SUCCESS;
        }
        $result = $followUp->run();
        $this->line("Reminded: {$result['reminded']}. Escalated: {$result['escalated']}.");

        return self::SUCCESS;
    }
}
