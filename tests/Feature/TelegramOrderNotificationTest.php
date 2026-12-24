<?php

use App\Enums\TradeInOrderStatus;
use App\Exceptions\TelegramApiException;
use App\Jobs\SendNewTradeInOrderTelegramNotification;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\User;
use App\Services\TelegramBotApiClient;
use App\Services\TelegramOrderMessageFormatter;
use App\Services\TradeInOrderService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function telegramNotificationStaff(): User
{
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();

    return $staff;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.group_chat_id' => '-1001234567890',
        'services.telegram.api_base_url' => 'https://api.telegram.org',
        'services.telegram.web_app_url' => 'https://buyback.example',
    ]);
});

it('queues a notification after a trade-in order has been created', function () {
    Queue::fake();
    $staff = telegramNotificationStaff();

    $order = app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
    ]);

    Queue::assertPushed(SendNewTradeInOrderTelegramNotification::class, fn ($job) => $job->orderId === $order->id);
});

it('sends and records a new-order notification only once', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 765]], 200),
    ]);
    $staff = telegramNotificationStaff();
    $order = TradeInOrder::factory()->for($staff, 'creator')->create([
        'device_name' => 'iPhone 15',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'quoted_price' => 14590000,
        'status' => TradeInOrderStatus::Pending,
    ]);
    $job = new SendNewTradeInOrderTelegramNotification($order->id);

    $job->handle(app(TelegramBotApiClient::class), app(TelegramOrderMessageFormatter::class));
    $job->handle(app(TelegramBotApiClient::class), app(TelegramOrderMessageFormatter::class));

    $notification = NotificationLog::query()->sole();
    expect($notification->status)->toBe('sent')
        ->and($notification->message_id)->toBe(765)
        ->and($notification->attempts)->toBe(1)
        ->and($notification->idempotency_key)->toBe("trade-in-order:{$order->id}:telegram:new-order")
        ->and($notification->payload['text'])->toContain($order->order_code)
        ->and($notification->payload['text'])->toContain('iPhone 15')
        ->and($notification->payload['text'])->toContain('14.590.000 ₫')
        ->and($notification->payload['text'])->toContain($staff->name)
        ->and($notification->payload['text'])->toContain('https://buyback.example/trade-in-orders/'.$order->id)
        ->and($notification->payload['reply_markup']['inline_keyboard'][0][0]['callback_data'])
        ->toBe('support_price:'.$order->id);
    Http::assertSentCount(1);
});

it('records a safe failure and leaves the created order intact for queue retry', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'secret-bearing provider response'], 500),
    ]);
    $order = TradeInOrder::factory()->create();
    $job = new SendNewTradeInOrderTelegramNotification($order->id);

    expect(fn () => $job->handle(app(TelegramBotApiClient::class), app(TelegramOrderMessageFormatter::class)))
        ->toThrow(TelegramApiException::class);

    $notification = NotificationLog::query()->sole();
    expect(TradeInOrder::query()->whereKey($order->id)->exists())->toBeTrue()
        ->and($notification->status)->toBe('failed')
        ->and($notification->attempts)->toBe(1)
        ->and($notification->error)->toBe('Không gửi được thông báo Telegram.')
        ->and($notification->error)->not->toContain('secret-bearing');
});
