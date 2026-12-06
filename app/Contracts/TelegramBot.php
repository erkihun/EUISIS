<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Telegram\TelegramResult;

/**
 * The system's Telegram bot (ADR 0060).
 *
 * Telegram is an extra way to tell a person that something waits for them in
 * the system. It never carries the content of a case, a letter or a request:
 * callers send a short notice and a link back into the system.
 *
 * Implementations must not throw on a delivery failure: a Telegram outage or
 * block must never abort the flow that triggered it. They return a result
 * that says what Telegram answered.
 */
interface TelegramBot
{
    /** A bot token is set and Telegram notices are switched on. */
    public function isEnabled(): bool;

    /** A bot token is set, whether or not notices are switched on. */
    public function isConfigured(): bool;

    /**
     * @param  array{label: string, url: string}|null  $button  one link button under the text
     */
    public function sendMessage(string $chatId, string $text, ?array $button = null): TelegramResult;

    /** The bot's @username, read from Telegram and remembered for a day. */
    public function username(): ?string;

    /**
     * Updates waiting for the bot (polling mode). Telegram refuses this while a
     * webhook is set; the result then carries error code 409.
     */
    public function getUpdates(int $offset, int $waitSeconds): TelegramResult;

    public function setWebhook(string $url, string $secret): TelegramResult;

    public function deleteWebhook(): TelegramResult;

    public function webhookInfo(): TelegramResult;
}
