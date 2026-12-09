<?php

declare(strict_types=1);

namespace Modules\Training\Application\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Training notices (ADR 0069): a round opened, needs sent, a need decided, an
 * invitation, a cancelled session, a finished training. The stored payload
 * holds the kind and plain values only, so the bell renders it in the
 * READER's language.
 */
class TrainingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $params  values the sentence names (title, date, institution in both languages)
     * @param  array<int|string, string>  $routeParams
     * @param  array<int, string>  $channels
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $params,
        public readonly string $routeName,
        public readonly array $routeParams,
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

        return [...$data, ...self::render($data, null), 'url' => route($this->routeName, $this->routeParams, false)];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = self::render($this->data(), null);

        return (new MailMessage)
            ->subject($text['title'])
            ->line($text['message'])
            ->action(__('training::messages.notifications.action'), route($this->routeName, $this->routeParams));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $kind = (string) ($data['kind'] ?? '');
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];
        $language = $locale ?? app()->getLocale();
        // An institution is named in the reader's language.
        $institution = $language === 'am'
            ? ($params['institution_am'] ?? $params['institution_en'] ?? '')
            : ($params['institution_en'] ?? $params['institution_am'] ?? '');
        $values = [
            'title' => (string) ($params['title'] ?? ''),
            'date' => (string) ($params['date'] ?? ''),
            'venue' => (string) ($params['venue'] ?? ''),
            'institution' => (string) $institution,
        ];

        return [
            'title' => (string) __("training::messages.notifications.{$kind}_subject", $values, $locale),
            'message' => (string) __("training::messages.notifications.{$kind}_body", $values, $locale),
        ];
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return ['module' => 'training', 'kind' => $this->kind, 'params' => $this->params];
    }
}
