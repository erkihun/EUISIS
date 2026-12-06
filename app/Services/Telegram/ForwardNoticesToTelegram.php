<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Contracts\TelegramBot;
use App\Jobs\SendTelegramNotices;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;
use Throwable;

/**
 * Every in-app notice (the bell) also reaches the person's Telegram, when
 * they linked it and kept notices on (ADR 0060).
 *
 * Hooked on the database channel, so every module's notification is covered
 * without each one naming Telegram in its via(), and nothing is sent to
 * Telegram that was not first recorded in the system.
 */
final class ForwardNoticesToTelegram
{
    public function __construct(private readonly TelegramBot $bot) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }

        try {
            if (! $this->bot->isEnabled()) {
                return;
            }

            $userId = (int) $event->notifiable->getKey();
            $wanted = TelegramLink::query()->where('user_id', $userId)->where('notices_enabled', true)->exists();
            if (! $wanted) {
                return;
            }

            // The default queue: the one every worker on this server listens to.
            SendTelegramNotices::dispatch($userId)->delay(now()->addSeconds(SendTelegramNotices::DELAY_SECONDS));
        } catch (Throwable $exception) {
            // The notice is already saved; Telegram is extra and must not break the action that sent it.
            report($exception);
        }
    }
}
