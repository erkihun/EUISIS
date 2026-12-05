<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Actions;

use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Domain\Models\CardRequest;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Verify, approve or reject every card request a list shows, one request at a
 * time through the same action a single request uses. Permission, organization
 * scope, state rules and audit rows are therefore exactly those of doing them
 * one by one; a request the actor may not act on, or that the single action
 * refuses, is left as it is and counted.
 */
readonly class BulkProcessCardRequestsAction
{
    public const STEPS = ['verify', 'approve', 'reject'];

    public function __construct(
        private VerifyCardRequestDataAction $verify,
        private ApproveCardRequestAction $approve,
        private RejectCardRequestAction $reject,
    ) {}

    /**
     * The statuses a request must be in for the step (CardRequest::allowsStep).
     *
     * @return list<string>
     */
    public static function statusesFor(string $step): array
    {
        return match ($step) {
            'verify' => [CardRequestStatus::Submitted->value],
            'approve' => [CardRequestStatus::Submitted->value, CardRequestStatus::Verified->value],
            'reject' => [CardRequestStatus::Draft->value, CardRequestStatus::Submitted->value, CardRequestStatus::Verified->value],
            default => throw new InvalidArgumentException("Unknown card request step [{$step}]."),
        };
    }

    /**
     * @param  Builder<CardRequest>  $query  the list's query, already scoped and filtered
     * @return array{done: int, skipped: int}
     */
    public function execute(Builder $query, User $actor, string $step, ?string $reason = null): array
    {
        $statuses = self::statusesFor($step);
        $done = 0;
        $skipped = 0;

        $query->clone()
            ->whereIn('status', $statuses)
            ->with(['employee.currentAssignment.organization'])
            ->lazyById(200)
            ->each(function (CardRequest $cardRequest) use ($actor, $step, $reason, &$done, &$skipped): void {
                if (! $actor->can($step, $cardRequest) || ! $cardRequest->allowsStep($step)) {
                    $skipped++;

                    return;
                }

                try {
                    // One request, one transaction: its change and its audit row
                    // stand or fall together, and a refusal touches nothing else.
                    DB::transaction(fn () => match ($step) {
                        'verify' => $this->verify->execute($cardRequest, $actor),
                        'approve' => $this->approve->execute($cardRequest, $actor),
                        'reject' => $this->reject->execute($cardRequest, $actor, (string) $reason),
                    });
                    $done++;
                } catch (DomainException|ValidationException) {
                    $skipped++;
                }
            });

        return ['done' => $done, 'skipped' => $skipped];
    }
}
