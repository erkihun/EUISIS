<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Services\SystemSettings\SystemSettingsService;

/**
 * The webhook's address and secret (ADR 0060).
 *
 * The secret is derived from the application key, so there is nothing more
 * to store or rotate by hand: a new APP_KEY needs `telegram:webhook set` again.
 */
final class TelegramWebhook
{
    public static function secret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook', (string) config('app.key'));
    }

    /** The address set under System Settings > Telegram, else this server's own route. */
    public static function url(SystemSettingsService $settings): string
    {
        $configured = trim((string) $settings->get('telegram', 'telegram_webhook_url', ''));

        return $configured !== '' ? $configured : route('telegram.webhook');
    }
}
