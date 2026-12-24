<?php

namespace App\Console\Commands;

use App\Services\TelegramBotApiClient;
use Illuminate\Console\Command;
use Throwable;

class ListTelegramGroupsCommand extends Command
{
    protected $signature = 'telegram:groups:list';

    protected $description = 'Show chat IDs from pending Telegram updates without printing message contents.';

    public function handle(TelegramBotApiClient $telegram): int
    {
        try {
            $updates = $telegram->getUpdates();
        } catch (Throwable) {
            $this->error('Could not read Telegram updates. Check configuration and whether a webhook is already active.');

            return self::FAILURE;
        }

        $chats = [];
        foreach ($updates as $update) {
            $message = $update['message'] ?? null;
            $chat = is_array($message) && is_array($message['chat'] ?? null) ? $message['chat'] : null;
            if ($chat === null || ! isset($chat['id']) || ! in_array($chat['type'] ?? null, ['group', 'supergroup'], true)) {
                continue;
            }

            $chats[(string) $chat['id']] = [
                'id' => (string) $chat['id'],
                'type' => (string) ($chat['type'] ?? 'unknown'),
                'title' => (string) ($chat['title'] ?? $chat['first_name'] ?? ''),
            ];
        }

        if ($chats === []) {
            $this->info('No chats found. Send a new message in the target group, then run this command again.');

            return self::SUCCESS;
        }

        $this->table(['Chat ID', 'Type', 'Name'], array_values($chats));

        return self::SUCCESS;
    }
}
