<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\TelegramBot;
use App\Models\TelegramLink;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\Telegram\TelegramLinkService;
use App\Services\Telegram\TelegramUpdateHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;

/**
 * Tells one person on Telegram that new notices wait for them (ADR 0060).
 *
 * It runs a minute after the first new notice, and one run covers every
 * notice that arrived meanwhile ("3 new notices"), so a busy approval day
 * is one message, not twenty. The message names no case, person or
 * subject: only how many notices there are and a button back into the system.
 */
final class SendTelegramNotices implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DELAY_SECONDS = 60;

    public int $tries = 5;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(TelegramBot $bot, TelegramLinkService $links, BrandingService $branding): void
    {
        if (! $bot->isEnabled()) {
            return;
        }

        $link = TelegramLink::query()->with('user')->where('user_id', $this->userId)->first();
        $user = $link?->user;
        if ($link === null || ! $link->notices_enabled || $user === null || ! $user->isActive()) {
            return;
        }

        $countedAt = now();
        $since = $link->last_notified_at ?? $link->linked_at;
        $notices = $user->unreadNotifications()
            ->where('created_at', '>', $since)
            ->where('created_at', '<=', $countedAt)
            ->latest()
            ->limit(100)
            ->get(['id', 'data']);

        if ($notices->isEmpty()) {
            return;
        }

        $count = $notices->count();
        $text = TelegramUpdateHandler::bilingual($branding, $count === 1 ? 'notice_one' : 'notice_many', ['count' => $count]);
        $url = $this->target($user, $count === 1 ? ($notices->first()->data['url'] ?? null) : null);
        $button = $url !== null ? ['label' => __('telegram.open', [], 'am').' · '.__('telegram.open', [], 'en'), 'url' => $url] : null;

        $result = $bot->sendMessage($link->chat_id, $text, $button);
        if (! $result->ok && $result->errorCode === 400 && $button !== null && ! $result->chatIsGone()) {
            // Telegram refuses some button addresses (a bare IP or a local name); the text alone still helps.
            $result = $bot->sendMessage($link->chat_id, $text."\n\n".$url);
        }

        if ($result->ok) {
            $link->forceFill(['last_notified_at' => $countedAt])->save();

            return;
        }

        if ($result->chatIsGone()) {
            $links->unlinkChat($link->chat_id, 'blocked_bot');

            return;
        }

        if ($result->retryAfter !== null) {
            $this->release($result->retryAfter + 1);

            return;
        }

        $this->release(60);
    }

    /** Where the button leads: the notice itself, else the person's notice list. */
    private function target(User $user, mixed $noticeUrl): ?string
    {
        if (is_string($noticeUrl) && $noticeUrl !== '') {
            if (str_starts_with($noticeUrl, '/') && ! str_starts_with($noticeUrl, '//')) {
                return url($noticeUrl);
            }

            $base = rtrim(url('/'), '/');
            if (str_starts_with($noticeUrl, $base.'/')) {
                return $noticeUrl;
            }
        }

        if ($user->employee_id !== null && Route::has('employee.notifications')) {
            return route('employee.notifications');
        }

        return url('/');
    }
}
