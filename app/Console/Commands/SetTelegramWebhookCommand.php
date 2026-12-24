<?php

namespace App\Console\Commands;

use App\Services\TelegramBotApiClient;
use Illuminate\Console\Command;
use Throwable;

class SetTelegramWebhookCommand extends Command
{
    protected $signature = 'telegram:webhook:set';

    protected $description = 'Register the configured HTTPS webhook with Telegram.';

    public function handle(TelegramBotApiClient $telegram): int
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $secret = (string) config('services.telegram.webhook_secret');

        if (! str_starts_with($baseUrl, 'https://')) {
            $this->error('APP_URL must be a public HTTPS URL.');

            return self::FAILURE;
        }

        if ($secret === '' || (string) config('services.telegram.bot_token') === '') {
            $this->error('Telegram bot token and webhook secret must be configured.');

            return self::FAILURE;
        }

        try {
            $telegram->setWebhook($baseUrl.'/api/telegram/webhook', $secret);
        } catch (Throwable) {
            $this->error('Telegram rejected the webhook configuration. Check configuration and connectivity.');

            return self::FAILURE;
        }

        $this->info('Telegram webhook registered.');

        return self::SUCCESS;
    }
}
