<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Models\User;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\KnowledgeSharing\Application\Notifications\KnowledgeSharingNotification;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Throwable;

/** Sends the knowledge-sharing notices. Channels follow the platform's notification settings. */
class KnowledgeNotifier
{
    private const MAX_RECIPIENTS = 50;

    public function __construct(private readonly SystemSettingsService $settings) {}

    /** A version waits for review: to the central reviewers, never to its own author. */
    public function toReviewers(KnowledgeItem $item): void
    {
        foreach ($this->holders('knowledge_sharing.review') as $user) {
            if ((int) $user->getKey() !== (int) $item->author_user_id) {
                $this->send($user, 'submitted', $item);
            }
        }
    }

    /** A reader reported a published item: to the central administrators. */
    public function toManagers(KnowledgeItem $item): void
    {
        foreach ($this->holders('knowledge_sharing.manage') as $user) {
            $this->send($user, 'reported', $item);
        }
    }

    /** published, returned, rejected, removed or restored: to the author. */
    public function toAuthor(KnowledgeItem $item, string $kind): void
    {
        $author = $item->author_user_id === null ? null : User::query()->find($item->author_user_id);
        if ($author !== null && $author->status === 'active') {
            $this->send($author, $kind, $item);
        }
    }

    /** Versions have waited past the time limit: one notice to each central reviewer, with the number. */
    public function overdue(int $count): int
    {
        $sent = 0;
        foreach ($this->holders('knowledge_sharing.review') as $user) {
            $sent += $this->send($user, 'overdue', null, $count) ? 1 : 0;
        }

        return $sent;
    }

    /** @return Collection<int, User> */
    private function holders(string $permission): Collection
    {
        try {
            return User::permission($permission)->where('status', 'active')->limit(self::MAX_RECIPIENTS)->get();
        } catch (Throwable) {
            // The permission is not registered yet (a fresh database before seeding): nobody holds it.
            return new Collection;
        }
    }

    private function send(User $user, string $kind, ?KnowledgeItem $item, int $count = 0): bool
    {
        $channels = $this->channelsFor($user);
        if ($channels === []) {
            return false;
        }

        try {
            $title = $item === null ? '' : (string) ($item->latestRevision()->value('title') ?? $item->title ?? '');
            $user->notify(new KnowledgeSharingNotification($kind, $item?->id, (string) ($item?->reference_number ?? ''), $title, $count, $channels));

            return true;
        } catch (Throwable $exception) {
            Log::warning('Knowledge sharing notification failed', ['knowledge_item_id' => $item?->id, 'kind' => $kind, 'exception' => $exception->getMessage()]);

            return false;
        }
    }

    /** @return array<int, string> */
    private function channelsFor(User $user): array
    {
        $group = SystemSettingsRegistry::GROUP_NOTIFICATIONS;
        $channels = [];
        if (filter_var($this->settings->get($group, 'database_notifications_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $channels[] = 'database';
        }
        if (filter_var($this->settings->get($group, 'email_notifications_enabled', false), FILTER_VALIDATE_BOOLEAN) && $user->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }
}
