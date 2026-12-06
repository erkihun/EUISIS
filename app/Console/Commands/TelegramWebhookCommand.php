<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\TelegramBot;
use App\Services\SystemSettings\SystemSettingsService;
use App\Services\Telegram\TelegramWebhook;
use Illuminate\Console\Command;

/**
 * Switches the bot between webhook and polling (ADR 0060).
 *
 *   telegram:webhook info     what Telegram has now
 *   telegram:webhook set      deliver to this server (needs public HTTPS)
 *   telegram:webhook delete   go back to polling (telegram:poll)
 */
final class TelegramWebhookCommand extends Command
{
    protected $signature = 'telegram:webhook {action=info : info, set or delete} {--url= : Address to use instead of the setting or this server\'s route}';

    protected $description = 'Show, set or remove the Telegram bot webhook';

    public function handle(TelegramBot $bot, SystemSettingsService $settings): int
    {
        if (! $bot->isConfigured()) {
            $this->error(__('telegram.not_configured', [], 'en'));

            return self::FAILURE;
        }

        $action = (string) $this->argument('action');

        if ($action === 'set') {
            $url = (string) ($this->option('url') ?: TelegramWebhook::url($settings));
            if (! str_starts_with(strtolower($url), 'https://')) {
                $this->error(__('telegram.webhook_needs_https', [], 'en').' ('.$url.') Keep polling with telegram:poll instead.');

                return self::FAILURE;
            }

            $result = $bot->setWebhook($url, TelegramWebhook::secret());
            $result->ok ? $this->info("Webhook set to {$url}.") : $this->error('Telegram refused: '.$result->description);

            return $result->ok ? self::SUCCESS : self::FAILURE;
        }

        if ($action === 'delete') {
            $result = $bot->deleteWebhook();
            $result->ok ? $this->info('Webhook removed; the scheduler polls with telegram:poll.') : $this->error('Telegram refused: '.$result->description);

            return $result->ok ? self::SUCCESS : self::FAILURE;
        }

        $result = $bot->webhookInfo();
        if (! $result->ok) {
            $this->error('Telegram did not answer: '.$result->description);

            return self::FAILURE;
        }

        $info = is_array($result->result) ? $result->result : [];
        $this->table(['Item', 'Value'], [
            ['Bot', '@'.($bot->username() ?? '?')],
            ['Mode', ($info['url'] ?? '') !== '' ? 'webhook' : 'polling (telegram:poll)'],
            ['Webhook URL', (string) ($info['url'] ?? '')],
            ['Pending updates', (string) ($info['pending_update_count'] ?? 0)],
            ['Last error', (string) ($info['last_error_message'] ?? '')],
        ]);

        return self::SUCCESS;
    }
}
