<?php

namespace App\Notifications;

use App\Services\Calendar\EthiopianCalendarService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Queued on `notifications` so mail/database delivery never blocks a request. */
class EmployeePortalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Kinds with a title of their own; every other kind is a reprint notice.
     * `card_expiring` and `card_expired` come from `id-cards:expire` (ADR 0074).
     */
    private const TITLES = ['card_expiring' => 'card_expiring_title', 'card_expired' => 'card_expired_title'];

    /**
     * @param  array<int, string>  $channels
     * @param  array<string, mixed>  $params  Facts the message names: `date` is a Y-m-d date, worded in the reader's calendar.
     */
    public function __construct(public string $kind, public array $channels, public array $params = [])
    {
        $this->onQueue('notifications');
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'module' => 'employee_portal', 'kind' => $this->kind, 'params' => $this->params,
            ...self::render(['kind' => $this->kind, 'params' => $this->params], null),
            'url' => $this->kind === 'officer_notice' ? '/id-cards/reprint-required' : '/my-portal/id-card',
        ];
    }

    /**
     * Title and message in the reader's language (as the daily-work notification renders them).
     *
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $locale ??= app()->getLocale();
        $kind = (string) ($data['kind'] ?? '');
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];
        if (is_string($params['date'] ?? null)) {
            $params['date'] = self::dateFor($params['date'], $locale);
        }

        return [
            'title' => (string) __('employee-portal.'.(self::TITLES[$kind] ?? 'reprint_required'), [], $locale),
            'message' => (string) __('employee-portal.'.$kind, $params, $locale),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = self::render(['kind' => $this->kind, 'params' => $this->params], null);

        return (new MailMessage)->subject($text['title'])->line($text['message']);
    }

    /** A Y-m-d date as the reader writes dates: Ethiopian calendar in Amharic, Gregorian otherwise. */
    private static function dateFor(string $date, string $locale): string
    {
        $day = Carbon::parse($date);

        return $locale === 'am'
            ? app(EthiopianCalendarService::class)->formatGregorianDateAsEthiopian($day, 'am', true)
            : $day->format('d M Y');
    }
}
