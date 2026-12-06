<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Actions\Audit\WriteAuditLogAction;
use App\Contracts\TelegramBot;
use App\Enums\AuditEventType;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Connects a user account to a Telegram chat (ADR 0060).
 *
 * The person asks for a link on their profile page. It opens the bot with a
 * one-time code (`t.me/<bot>?start=<code>`); when they press Start, the bot
 * receives the code and the chat it came from. The code is good for fifteen
 * minutes and once only, and only in a private chat, so nobody can attach
 * their Telegram to another person's account, or the other way round.
 */
final class TelegramLinkService
{
    public const CODE_MINUTES = 15;

    private const CODE_KEY = 'telegram:link-code:';

    private const PENDING_KEY = 'telegram:link-pending:';

    public function __construct(
        private readonly TelegramBot $bot,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /**
     * A fresh one-time link for this user; an older unused one stops working.
     *
     * @return array{url: string, expires_at: string}|null null when the bot cannot be reached
     */
    public function start(User $user): ?array
    {
        $username = $this->bot->username();
        if ($username === null) {
            return null;
        }

        $this->forgetPending($user);

        // Telegram allows A-Z, a-z, 0-9, _ and - in a start parameter, up to 64 characters.
        $code = Str::random(40);
        $expiresAt = now()->addMinutes(self::CODE_MINUTES);

        Cache::put(self::CODE_KEY.hash('sha256', $code), $user->getKey(), $expiresAt);
        $pending = ['url' => 'https://t.me/'.$username.'?start='.$code, 'expires_at' => $expiresAt->toIso8601String()];
        Cache::put(self::PENDING_KEY.$user->getKey(), $pending + ['code_hash' => hash('sha256', $code)], $expiresAt);

        return $pending;
    }

    /** @return array{url: string, expires_at: string}|null */
    public function pending(User $user): ?array
    {
        $pending = Cache::get(self::PENDING_KEY.$user->getKey());

        return is_array($pending) ? ['url' => (string) $pending['url'], 'expires_at' => (string) $pending['expires_at']] : null;
    }

    /**
     * Uses a code the bot received. Returns the account it was for, or null
     * when the code is unknown, used or expired.
     *
     * @param  array{username?: string|null, first_name?: string|null, last_name?: string|null}  $from
     */
    public function complete(string $code, string $chatId, array $from): ?User
    {
        if ($code === '' || strlen($code) > 64) {
            return null;
        }

        $userId = Cache::pull(self::CODE_KEY.hash('sha256', $code));
        $user = $userId !== null ? User::query()->find($userId) : null;
        if ($user === null || ! $user->isActive()) {
            return null;
        }

        Cache::forget(self::PENDING_KEY.$user->getKey());
        $hash = TelegramLink::hashChatId($chatId);
        $name = trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? ''));

        DB::transaction(function () use ($user, $chatId, $hash, $from, $name): void {
            // One chat belongs to one account: linking it here ends any other link it had.
            $previous = TelegramLink::query()->where('chat_id_hash', $hash)->where('user_id', '!=', $user->getKey())->first();
            if ($previous !== null) {
                $previous->delete();
                $this->audit->execute(AuditEventType::TelegramUnlinked, $user, $previous->user, newValues: ['reason' => 'linked_to_another_account']);
            }

            TelegramLink::query()->updateOrCreate(['user_id' => $user->getKey()], [
                'chat_id' => $chatId,
                'chat_id_hash' => $hash,
                'telegram_username' => isset($from['username']) ? Str::limit((string) $from['username'], 60, '') : null,
                'telegram_name' => $name !== '' ? Str::limit($name, 120, '') : null,
                'notices_enabled' => true,
                'linked_at' => now(),
                'last_notified_at' => now(),
            ]);
        });

        $this->audit->execute(AuditEventType::TelegramLinked, $user, $user, newValues: ['telegram_username' => $from['username'] ?? null]);

        return $user;
    }

    /** The person ended the link from the profile page. */
    public function unlink(User $user): bool
    {
        $this->forgetPending($user);
        $deleted = TelegramLink::query()->where('user_id', $user->getKey())->delete() > 0;
        if ($deleted) {
            $this->audit->execute(AuditEventType::TelegramUnlinked, $user, $user, newValues: ['reason' => 'by_user']);
        }

        return $deleted;
    }

    /**
     * The chat ended the link: /stop in the bot, the bot was blocked, or
     * Telegram says the chat is gone.
     */
    public function unlinkChat(string $chatId, string $reason): ?User
    {
        $link = TelegramLink::query()->with('user')->where('chat_id_hash', TelegramLink::hashChatId($chatId))->first();
        if ($link === null) {
            return null;
        }

        $link->delete();
        $this->audit->execute(AuditEventType::TelegramUnlinked, null, $link->user, newValues: ['reason' => $reason]);

        return $link->user;
    }

    public function setNotices(User $user, bool $enabled): void
    {
        TelegramLink::query()->where('user_id', $user->getKey())->update([
            'notices_enabled' => $enabled,
            // Turning notices back on does not send the backlog of the paused time.
            'last_notified_at' => now(),
        ]);
    }

    public function linkFor(User $user): ?TelegramLink
    {
        return TelegramLink::query()->where('user_id', $user->getKey())->first();
    }

    public function linkForChat(string $chatId): ?TelegramLink
    {
        return TelegramLink::query()->with('user')->where('chat_id_hash', TelegramLink::hashChatId($chatId))->first();
    }

    /**
     * What the profile page shows. Nothing when Telegram is off and the
     * person has no link, so nobody sees a button that cannot work.
     *
     * @return array<string, mixed>|null
     */
    public function state(User $user): ?array
    {
        $link = $this->linkFor($user);
        $enabled = $this->bot->isEnabled();
        if (! $enabled && $link === null) {
            return null;
        }

        return [
            'enabled' => $enabled,
            'linked' => $link !== null,
            'username' => $link?->telegram_username,
            'name' => $link?->telegram_name,
            'linked_at' => $link?->linked_at?->toIso8601String(),
            'notices_enabled' => $link?->notices_enabled ?? false,
            'pending' => $link === null ? $this->pending($user) : null,
            'code_minutes' => self::CODE_MINUTES,
        ];
    }

    private function forgetPending(User $user): void
    {
        $pending = Cache::pull(self::PENDING_KEY.$user->getKey());
        if (is_array($pending) && isset($pending['code_hash'])) {
            Cache::forget(self::CODE_KEY.$pending['code_hash']);
        }
    }
}
