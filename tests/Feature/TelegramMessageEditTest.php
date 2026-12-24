<?php

use App\Enums\TradeInOrderStatus;
use App\Exceptions\TelegramApiException;
use App\Jobs\EditTelegramTradeInOrderMessage;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\User;
use App\Services\TelegramBotApiClient;
use App\Services\TelegramOrderMessageFormatter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function telegramEditManager(): User
{
    $user = User::factory()->create();
    $user->role()->associate(Role::query()->where('name', 'manager')->firstOrFail());
    $user->save();

    return $user;
}

function telegramEditSetup(string $responseMode = 'success'): void
{
    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.group_chat_id' => '-1001234567890',
        'services.telegram.api_base_url' => 'https://api.telegram.org',
        'services.telegram.web_app_url' => 'https://buyback.example',
    ]);
    if ($responseMode === 'retry') {
        $attempt = 0;
        Http::fake([
            'api.telegram.org/*/editMessageText' => function () use (&$attempt) {
                $attempt++;

                return $attempt === 1
                    ? Http::response(['ok' => false, 'description' => 'sensitive provider text'], 500)
                    : Http::response(['ok' => true, 'result' => true], 200);
            },
        ]);

        return;
    }

    Http::fake([
        'api.telegram.org/*/editMessageText' => $responseMode === 'failure'
            ? Http::response(['ok' => false, 'description' => 'sensitive provider text'], 500)
            : Http::response(['ok' => true, 'result' => true], 200),
    ]);
}

function telegramEditOrderAndLog(User $manager): array
{
    $order = TradeInOrder::factory()->for($manager, 'creator')->create([
        'quoted_price' => 15000000,
        'supported_price' => 12000000,
        'supported_by' => $manager->id,
        'supported_at' => now(),
        'support_note' => 'Đã duyệt qua Telegram',
        'status' => TradeInOrderStatus::PriceSupported,
    ]);
    $notification = NotificationLog::factory()->for($order, 'order')->create([
        'status' => 'sent',
        'message_id' => 1234,
        'chat_id' => '-1001234567890',
        'idempotency_key' => "trade-in-order:{$order->id}:telegram:new-order",
        'payload' => ['text' => 'Original notification'],
    ]);

    return [$order, $notification];
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('edits the original Telegram message and records support details in notification log', function () {
    telegramEditSetup();
    $manager = telegramEditManager();
    [$order, $notification] = telegramEditOrderAndLog($manager);
    $job = new EditTelegramTradeInOrderMessage($order->id);

    $job->handle(app(TelegramBotApiClient::class), app(TelegramOrderMessageFormatter::class));
    $notification->refresh();

    expect($notification->edit_status)->toBe('edited')
        ->and($notification->edit_attempts)->toBe(1)
        ->and($notification->edited_at)->not->toBeNull()
        ->and($notification->status)->toBe('sent')
        ->and($notification->payload['text'])->toContain('Giá hỗ trợ: 12.000.000 ₫')
        ->and($notification->payload['text'])->toContain($manager->name)
        ->and($notification->payload['text'])->toContain('Đã duyệt qua Telegram')
        ->and($notification->payload['text'])->toContain('Trạng thái: Đã hỗ trợ giá');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
        && $request['message_id'] === 1234);
});

it('does not issue duplicate edits after the same support version has been edited', function () {
    telegramEditSetup();
    $manager = telegramEditManager();
    [$order, $notification] = telegramEditOrderAndLog($manager);
    $job = new EditTelegramTradeInOrderMessage($order->id);
    $formatter = app(TelegramOrderMessageFormatter::class);
    $client = app(TelegramBotApiClient::class);

    $job->handle($client, $formatter);
    $job->handle($client, $formatter);

    Http::assertSentCount(1);
    expect($notification->fresh()->edit_attempts)->toBe(1);
});

it('keeps supported price persisted when Telegram edit fails and safely retries', function () {
    telegramEditSetup('retry');
    $manager = telegramEditManager();
    [$order, $notification] = telegramEditOrderAndLog($manager);

    expect(fn () => (new EditTelegramTradeInOrderMessage($order->id))
        ->handle(app(TelegramBotApiClient::class), app(TelegramOrderMessageFormatter::class)))
        ->toThrow(TelegramApiException::class);

    $notification->refresh();
    expect($order->fresh()->supported_price)->toBe(12000000)
        ->and($notification->status)->toBe('sent')
        ->and($notification->edit_status)->toBe('failed')
        ->and($notification->edit_error)->toBe('Không cập nhật được tin nhắn Telegram.')
        ->and($notification->edit_attempts)->toBe(1);

    $job = new EditTelegramTradeInOrderMessage($order->id);
    $client = app(TelegramBotApiClient::class);
    $formatter = app(TelegramOrderMessageFormatter::class);
    $job->handle($client, $formatter);

    expect($order->fresh()->supported_price)->toBe(12000000)
        ->and($notification->fresh()->edit_status)->toBe('edited')
        ->and($notification->fresh()->edit_attempts)->toBe(2);
    Http::assertSentCount(2);
});
