<?php

use App\Services\TelegramBotApiClient;
use Illuminate\Support\Facades\Http;

it('accepts only authenticated updates from the configured Telegram group', function () {
    config([
        'services.telegram.webhook_secret' => 'codex-test_secret-15',
        'services.telegram.group_chat_id' => '-1001234567890',
    ]);
    $update = [
        'update_id' => 123,
        'message' => ['chat' => ['id' => -1001234567890, 'type' => 'supergroup']],
    ];

    $this->postJson('/api/telegram/webhook', $update, [
        'X-Telegram-Bot-Api-Secret-Token' => 'codex-test_secret-15',
    ])->assertOk()->assertExactJson(['ok' => true]);

    $this->postJson('/api/telegram/webhook', $update, [
        'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
    ])->assertForbidden();

    $update['message']['chat']['id'] = -1009876543210;
    $this->postJson('/api/telegram/webhook', $update, [
        'X-Telegram-Bot-Api-Secret-Token' => 'codex-test_secret-15',
    ])->assertForbidden();
});

it('rejects malformed updates and missing webhook configuration before handling them', function () {
    config([
        'services.telegram.webhook_secret' => 'codex-test_secret-15',
        'services.telegram.group_chat_id' => '-1001234567890',
    ]);
    $this->postJson('/api/telegram/webhook', ['update_id' => 'not-an-integer'], [
        'X-Telegram-Bot-Api-Secret-Token' => 'codex-test_secret-15',
    ])->assertUnprocessable();

    config(['services.telegram.webhook_secret' => null]);
    $this->postJson('/api/telegram/webhook', ['update_id' => 123], [
        'X-Telegram-Bot-Api-Secret-Token' => 'codex-test_secret-15',
    ])->assertServiceUnavailable();
});

it('calls Telegram API methods using configured credentials without a real token', function () {
    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.api_base_url' => 'https://api.telegram.org',
    ]);
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 55]], 200),
    ]);

    $client = app(TelegramBotApiClient::class);
    expect($client->sendMessage('-1001234567890', 'Test notification')['message_id'])->toBe(55)
        ->and($client->answerCallbackQuery('callback-1')['message_id'])->toBe(55)
        ->and($client->setWebhook('https://buyback.example/api/telegram/webhook', 'codex-test_secret-15')['message_id'])
        ->toBe(55);

    Http::assertSentCount(3);
});

it('refuses insecure webhook registration', function () {
    config(['services.telegram.bot_token' => 'fake-bot-token']);

    expect(fn () => app(TelegramBotApiClient::class)->setWebhook(
        'http://localhost/api/telegram/webhook',
        'codex-test_secret-15',
    ))->toThrow(InvalidArgumentException::class);
});
