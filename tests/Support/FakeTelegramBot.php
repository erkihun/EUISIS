<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\TelegramBot;
use App\Services\Telegram\TelegramResult;

/** Records what the system would send to Telegram (ADR 0060). */
final class FakeTelegramBot implements TelegramBot
{
    /** @var list<array{chat_id: string, text: string, button: array{label: string, url: string}|null}> */
    public array $sent = [];

    /** @var list<TelegramResult> answers for the next sendMessage calls, then ok */
    public array $sendResults = [];

    public function __construct(public bool $enabled = true, public bool $configured = true) {}

    public function isEnabled(): bool
    {
        return $this->enabled && $this->configured;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function sendMessage(string $chatId, string $text, ?array $button = null): TelegramResult
    {
        $this->sent[] = ['chat_id' => $chatId, 'text' => $text, 'button' => $button];

        return array_shift($this->sendResults) ?? new TelegramResult(true, ['message_id' => count($this->sent)]);
    }

    public function username(): ?string
    {
        return $this->configured ? 'agelgay_test_bot' : null;
    }

    public function getUpdates(int $offset, int $waitSeconds): TelegramResult
    {
        return new TelegramResult(true, []);
    }

    public function setWebhook(string $url, string $secret): TelegramResult
    {
        return new TelegramResult(true, true);
    }

    public function deleteWebhook(): TelegramResult
    {
        return new TelegramResult(true, true);
    }

    public function webhookInfo(): TelegramResult
    {
        return new TelegramResult(true, ['url' => '']);
    }

    /** @return list<string> */
    public function chats(): array
    {
        return array_map(fn (array $message): string => $message['chat_id'], $this->sent);
    }
}
