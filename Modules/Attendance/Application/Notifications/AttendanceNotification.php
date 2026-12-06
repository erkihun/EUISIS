<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Attendance correction notices: submitted (to the decider), approved /
 * rejected / recorded (to the employee). The stored payload holds the kind
 * and the date only, so the bell renders it in the READER's language.
 */
class AttendanceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, string> $channels */
    public function __construct(
        public readonly string $kind,
        public readonly string $correctionId,
        public readonly string $workDate,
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
            ->action(__('attendance::messages.notifications.action'), $this->path(true));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $kind = (string) ($data['kind'] ?? '');
        $params = ['date' => (string) ($data['work_date'] ?? '')];

        return [
            'title' => (string) __("attendance::messages.notifications.{$kind}_subject", $params, $locale),
            'message' => (string) __("attendance::messages.notifications.{$kind}_body", $params, $locale),
        ];
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return ['module' => 'attendance', 'kind' => $this->kind, 'correction_id' => $this->correctionId, 'work_date' => $this->workDate];
    }

    private function path(bool $absolute): string
    {
        return $this->kind === 'submitted'
            ? route('attendance.corrections.index', [], $absolute)
            : route('employee.attendance.index', [], $absolute);
    }
}
