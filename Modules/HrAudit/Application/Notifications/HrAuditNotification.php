<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Human resource audit notices (ADR 0070): to the institution when findings
 * are issued, sent back, accepted, closed, withdrawn or late; to the audit
 * team when the institution answers or reports a correction; to the head of
 * the audit unit when a finding is escalated.
 *
 * The stored payload holds the kind and the numbers only, so the bell renders
 * it in the READER's language (see render()). It never carries the text of a
 * finding or the name of an employee.
 */
class HrAuditNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, string> $channels */
    public function __construct(
        public readonly string $kind,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly string $reference,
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
            ->action(__('hr_audit::messages.notifications.action'), $this->path(true));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $kind = (string) ($data['kind'] ?? '');
        $params = ['reference' => (string) ($data['reference'] ?? ''), 'count' => (int) ($data['count'] ?? 0)];

        return [
            'title' => (string) __("hr_audit::messages.notifications.{$kind}_subject", $params, $locale),
            'message' => (string) __("hr_audit::messages.notifications.{$kind}_body", $params, $locale),
        ];
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return [
            'module' => 'hr_audit', 'kind' => $this->kind, 'subject_type' => $this->subjectType, 'subject_id' => $this->subjectId,
            'reference' => $this->reference, 'count' => $this->count,
        ];
    }

    private function path(bool $absolute): string
    {
        // The institution has no page for an audit as a whole: it opens its list of findings.
        return $this->subjectType === 'finding'
            ? route('hr-audit.findings.show', $this->subjectId, $absolute)
            : route('hr-audit.findings.index', [], $absolute);
    }
}
