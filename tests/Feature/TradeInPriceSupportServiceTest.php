<?php

use App\Enums\TradeInOrderStatus;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\TradeInStatusLog;
use App\Models\User;
use App\Services\TradeInPriceSupportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function managerForPriceSupportTest(): User
{
    $manager = User::factory()->create();
    $manager->role()->associate(Role::query()->where('name', 'manager')->firstOrFail());
    $manager->save();

    return $manager;
}

it('supports a price and keeps the PKD quote and final price separate', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = managerForPriceSupportTest();
    $order = TradeInOrder::factory()->create([
        'quoted_price' => 15000000,
        'final_price' => null,
    ]);

    $supportedOrder = app(TradeInPriceSupportService::class)->support(
        $manager,
        $order,
        12000000,
        'Duyệt giá thu mua.',
    );

    expect($supportedOrder->supported_price)->toBe(12000000)
        ->and($supportedOrder->supported_by)->toBe($manager->id)
        ->and($supportedOrder->supported_at)->not->toBeNull()
        ->and($supportedOrder->support_note)->toBe('Duyệt giá thu mua.')
        ->and($supportedOrder->quoted_price)->toBe(15000000)
        ->and($supportedOrder->final_price)->toBeNull()
        ->and($supportedOrder->status)->toBe(TradeInOrderStatus::PriceSupported);

    $this->assertDatabaseHas('trade_in_price_support_logs', [
        'order_id' => $order->id,
        'supported_by' => $manager->id,
        'quoted_price' => 15000000,
        'supported_price' => 12000000,
        'support_note' => 'Duyệt giá thu mua.',
    ]);
});

it('appends each price adjustment without overwriting earlier support history', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = managerForPriceSupportTest();
    $order = TradeInOrder::factory()->create(['quoted_price' => 15000000]);
    $service = app(TradeInPriceSupportService::class);
    $service->support($manager, $order, 12000000, 'Mức duyệt ban đầu.');

    $updatedOrder = $service->support($manager, $order, 11500000, 'Điều chỉnh theo trao đổi.');
    $logs = TradeInPriceSupportLog::query()->where('order_id', $order->id)->orderBy('id')->get();

    expect($updatedOrder->supported_price)->toBe(11500000)
        ->and($updatedOrder->quoted_price)->toBe(15000000)
        ->and($updatedOrder->final_price)->toBeNull()
        ->and($logs)->toHaveCount(2)
        ->and($logs[0]->supported_price)->toBe(12000000)
        ->and($logs[0]->support_note)->toBe('Mức duyệt ban đầu.')
        ->and($logs[1]->supported_price)->toBe(11500000)
        ->and($logs[1]->support_note)->toBe('Điều chỉnh theo trao đổi.')
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('forbids a user without support permission', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    $order = TradeInOrder::factory()->for($staff, 'creator')->create();

    expect(fn () => app(TradeInPriceSupportService::class)->support($staff, $order, 12000000))
        ->toThrow(AuthorizationException::class);

    expect($order->fresh()->supported_price)->toBeNull()
        ->and(TradeInPriceSupportLog::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('rejects invalid prices and orders in terminal states', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = managerForPriceSupportTest();
    $pendingOrder = TradeInOrder::factory()->create();

    expect(fn () => app(TradeInPriceSupportService::class)->support($manager, $pendingOrder, 0))
        ->toThrow(ValidationException::class);

    $completedOrder = TradeInOrder::factory()->create([
        'status' => TradeInOrderStatus::Completed,
        'final_price' => 10000000,
    ]);

    expect(fn () => app(TradeInPriceSupportService::class)->support($manager, $completedOrder, 12000000))
        ->toThrow(ValidationException::class);

    expect(TradeInPriceSupportLog::query()->count())->toBe(0)
        ->and($pendingOrder->fresh()->status)->toBe(TradeInOrderStatus::Pending)
        ->and($completedOrder->fresh()->final_price)->toBe(10000000);
});
