<?php

use App\Enums\TradeInOrderStatus;
use App\Models\Role;
use App\Models\TelegramAccount;
use App\Models\TelegramPendingAction;
use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function telegramPriceReplyManager(string $telegramUserId = '555100001'): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->role()->associate(Role::query()->where('name', 'manager')->firstOrFail());
    $user->save();
    TelegramAccount::query()->create([
        'user_id' => $user->id,
        'telegram_user_id' => $telegramUserId,
        'username' => 'manager_name',
        'is_verified' => true,
        'linked_at' => now(),
    ]);

    return $user;
}

function telegramPriceReplyPending(User $manager, array $overrides = []): TelegramPendingAction
{
    $order = TradeInOrder::factory()->for($manager, 'creator')->create([
        'quoted_price' => 15000000,
        'status' => TradeInOrderStatus::Pending,
    ]);

    return TelegramPendingAction::factory()->for($order, 'order')->create([
        'telegram_user_id' => $manager->telegramAccount->telegram_user_id,
        'chat_id' => '-1001234567890',
        'prompt_message_id' => 501,
        'action' => 'support_price',
        'expires_at' => now()->addMinutes(15),
        ...$overrides,
    ]);
}

function postTelegramPriceReply(object $testCase, TelegramPendingAction $pending, string $text, array $overrides = [])
{
    $message = [
        'message_id' => 900,
        'chat' => ['id' => $pending->chat_id, 'type' => 'supergroup'],
        'from' => ['id' => $pending->telegram_user_id],
        'reply_to_message' => ['message_id' => $pending->prompt_message_id],
        'text' => $text,
        ...$overrides,
    ];

    return $testCase->postJson('/api/telegram/webhook', [
        'update_id' => random_int(1, 999999999),
        'message' => $message,
    ], [
        'X-Telegram-Bot-Api-Secret-Token' => 'price-reply-test_secret',
    ]);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.webhook_secret' => 'price-reply-test_secret',
        'services.telegram.group_chat_id' => '-1001234567890',
        'services.telegram.api_base_url' => 'https://api.telegram.org',
    ]);
    Http::fake([
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 888]], 200),
    ]);
});

it('stores a valid supported price and consumes the pending prompt once', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager);
    $reply = postTelegramPriceReply($this, $pending, '22500000 | Máy đẹp, đủ phụ kiện');

    $reply->assertOk()->assertExactJson(['ok' => true]);
    $order = $pending->order->fresh();
    expect($order->supported_price)->toBe(22500000)
        ->and($order->supported_by)->toBe($manager->id)
        ->and($order->support_note)->toBe('Máy đẹp, đủ phụ kiện')
        ->and($order->status)->toBe(TradeInOrderStatus::PriceSupported)
        ->and($pending->fresh()->consumed_at)->not->toBeNull();

    postTelegramPriceReply($this, $pending->fresh(), '23000000')->assertOk();
    expect(TradeInPriceSupportLog::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('accepts a price without a note and preserves the action when input format is invalid', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager);

    postTelegramPriceReply($this, $pending, 'không phải giá')->assertOk();
    $pending->refresh();
    expect($pending->consumed_at)->toBeNull()
        ->and($pending->prompt_message_id)->toBe(888)
        ->and(TradeInPriceSupportLog::query()->count())->toBe(0);

    postTelegramPriceReply($this, $pending->fresh(), '0')->assertOk();
    expect($pending->fresh()->consumed_at)->toBeNull()
        ->and(TradeInPriceSupportLog::query()->count())->toBe(0);

    postTelegramPriceReply($this, $pending->fresh(), '22500000')->assertOk();
    expect($pending->order->fresh()->supported_price)->toBe(22500000)
        ->and($pending->order->fresh()->support_note)->toBeNull();
});

it('processes a duplicate Telegram update only once', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager);
    $update = [
        'update_id' => 99887766,
        'message' => [
            'message_id' => 901,
            'chat' => ['id' => $pending->chat_id, 'type' => 'supergroup'],
            'from' => ['id' => $pending->telegram_user_id],
            'reply_to_message' => ['message_id' => $pending->prompt_message_id],
            'text' => '22500000 | duyệt',
        ],
    ];
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'price-reply-test_secret'];

    $this->postJson('/api/telegram/webhook', $update, $headers)->assertOk();
    $this->postJson('/api/telegram/webhook', $update, $headers)->assertOk();

    expect(TradeInPriceSupportLog::query()->where('order_id', $pending->order_id)->count())->toBe(1)
        ->and($pending->fresh()->consumed_at)->not->toBeNull();
});

it('does not consume pending actions for a reply to the wrong prompt or from the wrong user', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager);

    postTelegramPriceReply($this, $pending, '22500000', [
        'reply_to_message' => ['message_id' => 999],
    ])->assertOk();
    postTelegramPriceReply($this, $pending, '22500000', [
        'from' => ['id' => '555100999'],
    ])->assertOk();

    expect($pending->fresh()->consumed_at)->toBeNull()
        ->and(TradeInPriceSupportLog::query()->count())->toBe(0);
});

it('rejects expired prompts without recording a supported price', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager, ['expires_at' => now()->subSecond()]);

    postTelegramPriceReply($this, $pending, '22500000')->assertOk();

    expect($pending->fresh()->consumed_at)->toBeNull()
        ->and(TradeInPriceSupportLog::query()->count())->toBe(0);
});

it('does not consume a pending action when the order is no longer eligible', function () {
    $manager = telegramPriceReplyManager();
    $pending = telegramPriceReplyPending($manager);
    $pending->order->update(['status' => TradeInOrderStatus::Cancelled]);

    postTelegramPriceReply($this, $pending, '22500000')->assertOk();

    expect($pending->fresh()->consumed_at)->toBeNull()
        ->and(TradeInPriceSupportLog::query()->count())->toBe(0);
});
