<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Contracts\TelegramBot;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Telegram Bot API over HTTPS, configured under System Settings > Telegram
 * (ADR 0060). The token sits in the request path, so it is kept out of every
 * log line and every error that leaves this class.
 */
class TelegramBotApi implements TelegramBot
{
    public const API_BASE = 'https://api.telegram.org';

    private const USERNAME_CACHE = 'telegram:bot-username:';

    public function __construct(private readonly SystemSettingsService $settings) {}

    public function isEnabled(): bool
    {
        return $this->isConfigured()
            && (bool) $this->settings->get('notifications', 'telegram_notifications_enabled', false);
    }

    public function isConfigured(): bool
    {
        return $this->token() !== '';
    }

    public function sendMessage(string $chatId, string $text, ?array $button = null): TelegramResult
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, 4000),
            'link_preview_options' => ['is_disabled' => true],
        ];

        if ($button !== null) {
            $payload['reply_markup'] = ['inline_keyboard' => [[['text' => $button['label'], 'url' => $button['url']]]]];
        }

        return $this->call('sendMessage', $payload);
    }

    public function username(): ?string
    {
        $token = $this->token();
        if ($token === '') {
            return null;
        }

        // Keyed by a hash of the token, so a new bot is read again at once.
        $key = self::USERNAME_CACHE.substr(hash('sha256', $token), 0, 16);
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $result = $this->call('getMe', []);
        $username = $result->ok && is_array($result->result) ? (string) ($result->result['username'] ?? '') : '';
        if ($username === '') {
            return null;
        }

        Cache::put($key, $username, now()->addDay());

        return $username;
    }

    public function getUpdates(int $offset, int $waitSeconds): TelegramResult
    {
        return $this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => max(0, min(50, $waitSeconds)),
            'allowed_updates' => ['message', 'my_chat_member'],
        ], extraSeconds: $waitSeconds);
    }

    public function setWebhook(string $url, string $secret): TelegramResult
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'my_chat_member'],
            'max_connections' => 10,
        ]);
    }

    public function deleteWebhook(): TelegramResult
    {
        return $this->call('deleteWebhook', []);
    }

    public function webhookInfo(): TelegramResult
    {
        return $this->call('getWebhookInfo', []);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function call(string $method, array $payload, int $extraSeconds = 0): TelegramResult
    {
        $token = $this->token();
        if ($token === '') {
            return TelegramResult::failed('Telegram bot token is not set.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout($this->timeout() + max(0, $extraSeconds))
                ->post(self::API_BASE.'/bot'.$token.'/'.$method, $payload);

            $body = $response->json();
            if (! is_array($body)) {
                return TelegramResult::failed('Telegram returned no JSON (HTTP '.$response->status().').', $response->status());
            }

            if (($body['ok'] ?? false) === true) {
                return new TelegramResult(true, $body['result'] ?? null);
            }

            $result = new TelegramResult(
                false,
                null,
                (int) ($body['error_code'] ?? $response->status()),
                (string) ($body['description'] ?? 'Unknown Telegram error.'),
                isset($body['parameters']['retry_after']) ? (int) $body['parameters']['retry_after'] : null,
            );

            // A blocked bot is a person's choice, not a fault worth a warning.
            if (! $result->chatIsGone() && $method !== 'getUpdates') {
                Log::warning('Telegram refused a request.', ['method' => $method, 'code' => $result->errorCode, 'description' => $result->description]);
            }

            return $result;
        } catch (Throwable $exception) {
            $message = str_replace($token, '[token]', $exception->getMessage());
            Log::warning('Telegram request failed.', ['method' => $method, 'error' => $message]);

            return TelegramResult::failed($message);
        }
    }

    private function token(): string
    {
        try {
            return trim((string) $this->settings->get('telegram', 'telegram_bot_token', ''));
        } catch (Throwable) {
            return '';
        }
    }

    private function timeout(): int
    {
        return max(1, min(120, (int) $this->settings->get('telegram', 'telegram_timeout_seconds', 10)));
    }
}
