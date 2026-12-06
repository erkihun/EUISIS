<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Contracts\TelegramBot;
use App\Services\Branding\BrandingService;
use Throwable;

/**
 * Handles what people send to the bot, from the webhook or from polling
 * (ADR 0060). The bot understands three things: /start with a link code,
 * /stop, and anything else (a short help text). It never answers questions
 * about cases or records.
 */
final class TelegramUpdateHandler
{
    public function __construct(
        private readonly TelegramBot $bot,
        private readonly TelegramLinkService $links,
        private readonly BrandingService $branding,
    ) {}

    /** @param  array<string, mixed>  $update */
    public function handle(array $update): void
    {
        if (isset($update['my_chat_member']) && is_array($update['my_chat_member'])) {
            $this->chatMemberChanged($update['my_chat_member']);

            return;
        }

        $message = $update['message'] ?? null;
        if (! is_array($message) || ! isset($message['chat']['id'])) {
            return;
        }

        $chatId = (string) $message['chat']['id'];
        if (($message['chat']['type'] ?? '') !== 'private') {
            // Codes are refused outside a private chat: a group would tie one account to many people.
            $this->reply($chatId, 'private_only');

            return;
        }

        $text = trim((string) ($message['text'] ?? ''));
        $from = is_array($message['from'] ?? null) ? $message['from'] : [];

        if (preg_match('#^/start(?:@\w+)?(?:\s+([A-Za-z0-9_-]{1,64}))?\s*$#', $text, $match) === 1) {
            $code = $match[1] ?? '';
            if ($code === '') {
                $this->reply($chatId, $this->links->linkForChat($chatId) !== null ? 'already_linked' : 'not_linked');

                return;
            }

            $user = $this->links->complete($code, $chatId, [
                'username' => isset($from['username']) ? (string) $from['username'] : null,
                'first_name' => isset($from['first_name']) ? (string) $from['first_name'] : null,
                'last_name' => isset($from['last_name']) ? (string) $from['last_name'] : null,
            ]);
            $user !== null
                ? $this->reply($chatId, 'linked', ['name' => (string) $user->name])
                : $this->reply($chatId, 'code_invalid');

            return;
        }

        if (preg_match('#^/stop(?:@\w+)?\s*$#', $text) === 1) {
            $this->links->unlinkChat($chatId, 'stop_command') !== null
                ? $this->reply($chatId, 'stopped')
                : $this->reply($chatId, 'not_linked');

            return;
        }

        $this->reply($chatId, $this->links->linkForChat($chatId) !== null ? 'help' : 'not_linked');
    }

    /**
     * The person blocked the bot (status "kicked") or deleted the chat:
     * the link ends at once rather than at the next failed notice.
     *
     * @param  array<string, mixed>  $change
     */
    private function chatMemberChanged(array $change): void
    {
        $status = $change['new_chat_member']['status'] ?? null;
        $chatId = $change['chat']['id'] ?? null;
        if ($chatId === null || ! in_array($status, ['kicked', 'left'], true)) {
            return;
        }

        $this->links->unlinkChat((string) $chatId, 'blocked_bot');
    }

    /** @param  array<string, string>  $params */
    private function reply(string $chatId, string $key, array $params = []): void
    {
        try {
            $this->bot->sendMessage($chatId, self::bilingual($this->branding, $key, $params));
        } catch (Throwable) {
            // The gateway does not throw; a reply that fails is only a missed courtesy.
        }
    }

    /**
     * Amharic first, then English: a chat has no language setting the system
     * can read, and most people who use the bot read Amharic.
     *
     * @param  array<string, string|int>  $params
     */
    public static function bilingual(BrandingService $branding, string $key, array $params = []): string
    {
        $am = __('telegram.'.$key, $params + ['app' => $branding->brandName('am')], 'am');
        $en = __('telegram.'.$key, $params + ['app' => $branding->brandName('en')], 'en');

        return $am === $en ? $am : $am."\n\n".$en;
    }
}
