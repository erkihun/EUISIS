<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Knowledge-sharing notices: submitted and overdue (to the central
 * reviewers), reported (to the central administrators), and published /
 * returned / rejected / removed / restored (to the author). One notice per
 * step, sent after the transaction commits; a delivery failure never undoes a
 * decision.
 *
 * The stored payload holds the kind, the reference and the title only, so the
 * bell renders it in the READER's language (see render()).
 */
class KnowledgeSharingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, string> $channels */
    public function __construct(
        public readonly string $kind,
        public readonly ?string $itemId,
        public readonly string $referenceNumber,
        public readonly string $title,
        public readonly int $count,
        public readonly array $channels,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $data = $this->data();

        return [...$data, ...self::render($data, null), 'url' => $this->path(false)];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = self::render($this->data(), null);

        return (new MailMessage)
            ->subject($text['title'])
            ->line($text['message'])
            ->action(__('knowledge_sharing::messages.notifications.action'), $this->path(true));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $kind = (string) ($data['kind'] ?? '');
        $params = [
            'reference' => (string) ($data['reference_number'] ?? ''),
            'title' => (string) ($data['item_title'] ?? ''),
            'count' => (int) ($data['count'] ?? 0),
        ];

        return [
            'title' => (string) __("knowledge_sharing::messages.notifications.{$kind}_subject", $params, $locale),
            'message' => (string) __("knowledge_sharing::messages.notifications.{$kind}_body", $params, $locale),
        ];
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return [
            'module' => 'knowledge_sharing', 'kind' => $this->kind, 'item_id' => $this->itemId,
            'reference_number' => $this->referenceNumber, 'item_title' => $this->title, 'count' => $this->count,
        ];
    }

    private function path(bool $absolute): string
    {
        return match ($this->kind) {
            'submitted', 'overdue' => route('knowledge-sharing.review.index', [], $absolute),
            'reported' => route('knowledge-sharing.review.index', ['tab' => 'reports'], $absolute),
            'published', 'restored' => route('knowledge-sharing.show', ['item' => $this->itemId], $absolute),
            default => route('knowledge-sharing.mine.index', [], $absolute),
        };
    }
}
