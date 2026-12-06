<?php

declare(strict_types=1);

namespace App\Services\Telegram;

/**
 * What Telegram answered to one Bot API call. A call that never reached
 * Telegram (no token, network error) has error code 0.
 */
final readonly class TelegramResult
{
    public function __construct(
        public bool $ok,
        public mixed $result = null,
        public int $errorCode = 0,
        public string $description = '',
        public ?int $retryAfter = null,
    ) {}

    public static function failed(string $description, int $errorCode = 0): self
    {
        return new self(false, null, $errorCode, $description);
    }

    /**
     * The person blocked the bot, deleted their account or the chat is gone:
     * sending there again will never work, so the link is removed.
     */
    public function chatIsGone(): bool
    {
        if ($this->ok) {
            return false;
        }

        if ($this->errorCode === 403) {
            return true;
        }

        return $this->errorCode === 400 && str_contains(strtolower($this->description), 'chat not found');
    }
}
