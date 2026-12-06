<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Telegram\TelegramUpdateHandler;
use App\Services\Telegram\TelegramWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives the bot's updates when the server has a public HTTPS address and
 * `php artisan telegram:webhook set` was run (ADR 0060). Telegram sends the
 * secret given at that moment in a header; any other caller is refused.
 * Without a webhook, `telegram:poll` fetches the same updates instead.
 */
final class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramUpdateHandler $handler): JsonResponse
    {
        $given = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if (! hash_equals(TelegramWebhook::secret(), $given)) {
            return response()->json(['ok' => false], 403);
        }

        $update = $request->json()->all();
        if (is_array($update) && $update !== []) {
            $handler->handle($update);
        }

        // Always 200 for a genuine call: Telegram would otherwise resend the same update.
        return response()->json(['ok' => true]);
    }
}
