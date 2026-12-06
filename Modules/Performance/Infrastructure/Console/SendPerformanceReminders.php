<?php

declare(strict_types=1);

namespace Modules\Performance\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Performance\Application\Services\EpmsSettings;
use Modules\Performance\Application\Services\PerformanceReminders;

/** Daily reminders for agreements, plans and self-assessments that are waiting on someone. */
class SendPerformanceReminders extends Command
{
    protected $signature = 'performance:send-reminders';

    protected $description = 'Remind employees, managers and approvers about waiting performance steps';

    public function handle(PerformanceReminders $reminders, EpmsSettings $settings): int
    {
        if (! $settings->enabled()) {
            $this->info('Performance management is switched off; no reminders sent.');

            return self::SUCCESS;
        }

        $sent = $reminders->send();

        $this->info(sprintf('Performance reminders sent: %d agreements, %d plans, %d self-assessments.', $sent['agreements'], $sent['plans'], $sent['self_assessments']));

        return self::SUCCESS;
    }
}
