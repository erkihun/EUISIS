<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Contracts\TelegramBot;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Telegram\TelegramLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The signed-in person's own Telegram link (ADR 0060): ask for a one-time
 * link, pause or resume notices, or disconnect. There is no route that
 * names another account.
 */
final class TelegramLinkController extends Controller
{
    public function __construct(private readonly TelegramLinkService $links) {}

    public function start(Request $request, TelegramBot $bot): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $bot->isEnabled()) {
            return back()->with('flash', ['message' => __('telegram_profile.unavailable'), 'type' => 'error']);
        }

        if ($this->links->linkFor($user) !== null) {
            return back()->with('flash', ['message' => __('telegram_profile.already_linked'), 'type' => 'info']);
        }

        if ($this->links->start($user) === null) {
            return back()->with('flash', ['message' => __('telegram_profile.bot_unreachable'), 'type' => 'error']);
        }

        return back()->with('flash', ['message' => __('telegram_profile.link_ready', ['minutes' => TelegramLinkService::CODE_MINUTES]), 'type' => 'success']);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(['notices_enabled' => ['required', 'boolean']]);

        /** @var User $user */
        $user = $request->user();
        if ($this->links->linkFor($user) === null) {
            return back()->with('flash', ['message' => __('telegram_profile.not_linked'), 'type' => 'error']);
        }

        $this->links->setNotices($user, (bool) $validated['notices_enabled']);

        return back()->with('flash', [
            'message' => __($validated['notices_enabled'] ? 'telegram_profile.notices_on' : 'telegram_profile.notices_off'),
            'type' => 'success',
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->links->unlink($user);

        return back()->with('flash', ['message' => __('telegram_profile.unlinked'), 'type' => 'success']);
    }
}
