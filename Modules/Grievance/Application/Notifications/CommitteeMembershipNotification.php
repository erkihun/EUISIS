<?php

declare(strict_types=1);

namespace Modules\Grievance\Application\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an employee about their own committee seat (ADR 0043): named to a
 * committee, the committee approved, the term ended. Carries the committee's
 * names and the member's role only — no case content. Rendered at read time
 * in the reader's language by NotificationPresenter.
 */
class CommitteeMembershipNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const KINDS = ['named_pending', 'appointed', 'committee_approved', 'term_ended'];

    /** @param  list<string>  $channels */
    public function __construct(
        public string $kind,
        public string $committeeNameEn,
        public ?string $committeeNameAm,
        public string $role,
        public array $channels,
        public string $url = '/my-portal/committees',
    ) {
        $this->onQueue('notifications');
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'module' => 'committee',
            'kind' => $this->kind,
            'committee_name_en' => $this->committeeNameEn,
            'committee_name_am' => $this->committeeNameAm,
            'role' => $this->role,
            'url' => $this->url,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $locale ??= app()->getLocale();
        $name = $locale === 'am' && ! empty($data['committee_name_am']) ? (string) $data['committee_name_am'] : (string) ($data['committee_name_en'] ?? '');
        $roleKey = 'committees.roles.'.($data['role'] ?? 'member');
        $role = (string) __($roleKey, [], $locale);
        $kind = in_array($data['kind'] ?? null, self::KINDS, true) ? (string) $data['kind'] : 'appointed';

        return [
            'title' => (string) __('committees.notifications.title', [], $locale),
            'message' => (string) __('committees.notifications.'.$kind, ['committee' => $name, 'role' => $role === $roleKey ? (string) ($data['role'] ?? '') : $role], $locale),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = self::render($this->toArray($notifiable), null);

        return (new MailMessage)
            ->subject($text['title'])
            ->line($text['message'])
            ->action((string) __('committees.notifications.open'), url($this->url));
    }
}
