<?php

use App\Enums\TradeInOrderStatus;
use App\Models\Role;
use App\Models\TelegramAccount;
use App\Models\TelegramCallbackLog;
use App\Models\TelegramPendingAction;
use App\Models\TradeInOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function telegramCallbackActor(string $role, string $telegramUserId, bool $active = true): User
{
    $user = User::factory()->create(['is_active' => $active]);
    $user->role()->associate(Role::query()->where('name', $role)->firstOrFail());
    $user->save();

    TelegramAccount::query()->create([
        'user_id' => $user->id,
        'telegram_user_id' => $telegramUserId,
        'username' => 'mutable_username',
        'is_verified' => true,
        'linked_at' => now(),
    ]);

    return $user;
}

function telegramSupportCallback(string $callbackId, string $telegramUserId, int $orderId, string $chatId = '-1001234567890'): array
{
    return [
        'update_id' => random_int(1, 999999999),
        'callback_query' => [
            'id' => $callbackId,
            'from' => ['id' => $telegramUserId],
            'message' => ['message_id' => 501, 'chat' => ['id' => $chatId, 'type' => 'supergroup']],
            'data' => 'support_price:'.$orderId,
        ],
    ];
}

function fakeTelegramCallbackApi(): void
{
    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.webhook_secret' => 'callback-test_secret',
        'services.telegram.group_chat_id' => '-1001234567890',
        'services.telegram.api_base_url' => 'https://api.telegram.org',
    ]);
    Http::fake([
        'api.telegram.org/*/answerCallbackQuery' => Http::response(['ok' => true, 'result' => true], 200),
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 777]], 200),
    ]);
}

function postTelegramSupportCallback(object $testCase, array $update)
{
    return $testCase->postJson('/api/telegram/webhook', $update, [
        'X-Telegram-Bot-Api-Secret-Token' => 'callback-test_secret',
    ]);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeTelegramCallbackApi();
});

it('rejects callbacks from users without a verified Telegram link', function () {
    $order = TradeInOrder::factory()->create();

    postTelegramSupportCallback($this, telegramSupportCallback('callback-unlinked', '555000111', $order->id))
        ->assertOk();

    expect(TelegramCallbackLog::query()->sole()->status)->toBe('rejected')
        ->and(TelegramPendingAction::query()->count())->toBe(0);
    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/answerCallbackQuery'));
    Http::assertNotSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'));
});

it('rejects verified linked users who do not have support-price permission', function () {
    telegramCallbackActor('staff', '555000112');
    $order = TradeInOrder::factory()->create();

    postTelegramSupportCallback($this, telegramSupportCallback('callback-no-permission', '555000112', $order->id))
        ->assertOk();

    expect(TelegramCallbackLog::query()->sole()->status)->toBe('rejected')
        ->and(TelegramPendingAction::query()->count())->toBe(0);
});

it('rejects verified Telegram accounts belonging to inactive employees', function () {
    telegramCallbackActor('manager', '555000117', active: false);
    $order = TradeInOrder::factory()->create();

    postTelegramSupportCallback($this, telegramSupportCallback('callback-inactive', '555000117', $order->id))
        ->assertOk();

    expect(TelegramCallbackLog::query()->sole()->status)->toBe('rejected')
        ->and(TelegramPendingAction::query()->count())->toBe(0);
});

it('rejects callbacks from a chat other than the configured group', function () {
    telegramCallbackActor('manager', '555000113');
    $order = TradeInOrder::factory()->create();
    $update = telegramSupportCallback('callback-wrong-group', '555000113', $order->id, '-1009999999999');

    postTelegramSupportCallback($this, $update)->assertForbidden();

    expect(TelegramCallbackLog::query()->count())->toBe(0)
        ->and(TelegramPendingAction::query()->count())->toBe(0);
});

it('does not send a duplicate prompt for a callback query received twice', function () {
    telegramCallbackActor('manager', '555000114');
    $order = TradeInOrder::factory()->create();
    $update = telegramSupportCallback('callback-duplicate', '555000114', $order->id);

    postTelegramSupportCallback($this, $update)->assertOk();
    postTelegramSupportCallback($this, $update)->assertOk();

    expect(TelegramCallbackLog::query()->count())->toBe(1)
        ->and(TelegramPendingAction::query()->count())->toBe(1);
    Http::assertSentCount(3);
    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage')
        && data_get($request->data(), 'reply_markup.force_reply') === true);
});

it('rejects malformed callback data and orders that cannot be supported', function () {
    telegramCallbackActor('manager', '555000115');
    $order = TradeInOrder::factory()->create(['status' => TradeInOrderStatus::Cancelled]);
    $invalidData = telegramSupportCallback('callback-bad-data', '555000115', $order->id);
    $invalidData['callback_query']['data'] = 'support_price:'.$order->id.':unexpected';
    postTelegramSupportCallback($this, $invalidData)->assertOk();

    postTelegramSupportCallback($this, telegramSupportCallback('callback-terminal', '555000115', $order->id))->assertOk();

    expect(TelegramCallbackLog::query()->count())->toBe(2)
        ->and(TelegramCallbackLog::query()->where('status', 'rejected')->count())->toBe(2)
        ->and(TelegramPendingAction::query()->count())->toBe(0);
});

it('answers a valid callback promptly and creates a 15-minute ForceReply action', function () {
    $manager = telegramCallbackActor('manager', '555000116');
    $order = TradeInOrder::factory()->create(['status' => TradeInOrderStatus::Pending]);

    postTelegramSupportCallback($this, telegramSupportCallback('callback-valid', '555000116', $order->id))
        ->assertOk()->assertExactJson(['ok' => true]);

    $log = TelegramCallbackLog::query()->sole();
    $pending = TelegramPendingAction::query()->sole();
    expect($log->status)->toBe('prompted')
        ->and($log->telegram_user_id)->toBe('555000116')
        ->and($log->order_id)->toBe($order->id)
        ->and($pending->order_id)->toBe($order->id)
        ->and($pending->telegram_user_id)->toBe('555000116')
        ->and($pending->chat_id)->toBe('-1001234567890')
        ->and($pending->action)->toBe('support_price')
        ->and($pending->expires_at->between(now()->addMinutes(14), now()->addMinutes(16)))->toBeTrue();

    Http::assertSentInOrder([
        fn (ClientRequest $request) => str_ends_with($request->url(), '/answerCallbackQuery'),
        fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'),
    ]);
    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage')
        && data_get($request->data(), 'reply_markup.force_reply') === true);
    expect($manager->is_active)->toBeTrue();
});
