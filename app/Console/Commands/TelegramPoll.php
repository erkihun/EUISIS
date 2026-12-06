<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\TelegramBot;
use App\Services\Telegram\TelegramUpdateHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fetches what people sent to the bot when no webhook is set (ADR 0060).
 *
 * Telegram needs a public HTTPS address for a webhook; a server without one
 * polls instead. The scheduler runs this every minute; each run long-polls
 * for up to --seconds, so a person who presses Start waits a few seconds.
 * While a webhook is set Telegram refuses polling (409) and this run ends.
 */
final class TelegramPoll extends Command
{
    public const OFFSET_KEY = 'telegram:update-offset';

    protected $signature = 'telegram:poll {--seconds=50 : How long this run keeps listening}';

    protected $description = 'Fetch messages sent to the Telegram bot (when no webhook is set)';

    public function handle(TelegramBot $bot, TelegramUpdateHandler $handler): int
    {
        if (! $bot->isEnabled()) {
            return self::SUCCESS;
        }

        $deadline = microtime(true) + max(0, min(55, (int) $this->option('seconds')));
        $handled = 0;

        do {
            $wait = (int) max(0, min(25, floor($deadline - microtime(true))));
            $offset = (int) Cache::get(self::OFFSET_KEY, 0);
            $result = $bot->getUpdates($offset, $wait);

            if (! $result->ok) {
                if ($result->errorCode === 409) {
                    $this->line('A webhook is set; Telegram delivers updates there.');

                    return self::SUCCESS;
                }

                $this->warn('Telegram did not answer: '.$result->description);

                return self::FAILURE;
            }

            foreach (is_array($result->result) ? $result->result : [] as $update) {
                if (! is_array($update) || ! isset($update['update_id'])) {
                    continue;
                }

                // Move past the update first: one that fails must not block the queue forever.
                Cache::forever(self::OFFSET_KEY, (int) $update['update_id'] + 1);
                try {
                    $handler->handle($update);
                    $handled++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        } while ($wait > 0 && microtime(true) < $deadline);

        if ($handled > 0) {
            $this->info("Handled {$handled} Telegram update(s).");
        }

        return self::SUCCESS;
    }
}
