<?php

declare(strict_types=1);

namespace Modules\Feedback\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Feedback\Application\Services\PublicFeedbackRoutingService;

/**
 * ADR 0052: the handler of a public Tip-off is the staff of the work unit the
 * institution designated for Tip-offs. New Tip-offs reach it on arrival; this
 * hands over the ones that were left unrouted before that rule. Safe to run
 * again: a Tip-off that already has a handler is not touched.
 */
class RouteWaitingTipOffs extends Command
{
    protected $signature = 'tip-offs:route-waiting';

    protected $description = 'Hand unrouted Tip-offs to the Tip-off unit of their institution';

    public function handle(PublicFeedbackRoutingService $routing): int
    {
        $this->info('Handed '.$routing->routeWaitingTipOffs().' Tip-off(s) to the Tip-off unit of their institution.');

        return self::SUCCESS;
    }
}
