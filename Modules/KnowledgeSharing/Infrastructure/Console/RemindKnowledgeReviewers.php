<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Infrastructure\Console;

use App\Support\Features;
use Illuminate\Console\Command;
use Modules\KnowledgeSharing\Application\Services\KnowledgeNotifier;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;

/**
 * Once a day: when knowledge has waited for review longer than the settings
 * allow, each central reviewer gets one notice with the number waiting.
 */
class RemindKnowledgeReviewers extends Command
{
    protected $signature = 'knowledge-sharing:remind-reviewers';

    protected $description = 'Tell the central reviewers how much shared knowledge has waited past the review time limit.';

    public function handle(KnowledgeNotifier $notifier): int
    {
        if (! Features::enabled('knowledge_sharing')) {
            $this->info('Knowledge sharing is switched off.');

            return self::SUCCESS;
        }

        $overdue = KnowledgeRevision::query()->where('status', KnowledgeStatus::Submitted->value)->where('due_at', '<', now())->count();
        if ($overdue === 0) {
            $this->info('Nothing is overdue.');

            return self::SUCCESS;
        }
        $sent = $notifier->overdue($overdue);
        $this->info("{$overdue} overdue; {$sent} reviewer(s) told.");

        return self::SUCCESS;
    }
}
