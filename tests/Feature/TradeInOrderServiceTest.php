<?php

use App\Enums\TradeInOrderStatus;
use App\Events\TradeInOrderCreated;
use App\Exceptions\IdempotencyKeyConflictException;
use App\Exceptions\InvalidPkdDeviceSelectionException;
use App\Exceptions\PkdMockDataUnavailableException;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\TradeInStatusLog;
use App\Models\User;
use App\Services\TradeInOrderService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('creates one order with a PKD price snapshot and initial status history', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    Event::fake([TradeInOrderCreated::class]);

    $order = app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'customer_name' => 'Khách thử',
        'customer_phone' => '0900000000',
        'imei' => '123456789012345',
        'idempotency_key' => 'task10-order-create-1',
    ]);

    expect($order->quoted_price)->toBe(14590000)
        ->and($order->status)->toBe(TradeInOrderStatus::Pending)
        ->and($order->created_by)->toBe($staff->id)
        ->and($order->assigned_to)->toBe($staff->id)
        ->and($order->device_snapshot)->toBeArray()
        ->and($order->quote_snapshot['source'])->toBe('pkd_mock_catalog')
        ->and($order->quote_snapshot['selected_price']['variant_label'])->toBe('ĐEN');

    $this->assertDatabaseCount('trade_in_orders', 1);
    $this->assertDatabaseHas('trade_in_status_logs', [
        'order_id' => $order->id,
        'actor_id' => $staff->id,
        'from_status' => null,
        'to_status' => 'pending',
    ]);
    Event::assertDispatched(TradeInOrderCreated::class, fn (TradeInOrderCreated $event) => $event->orderId === $order->id);
});

it('rejects invalid order data without creating an order', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();

    expect(fn () => app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'customer_phone' => str_repeat('1', 31),
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('trade_in_orders', 0);
});

it('does not create an order when PKD cannot quote the selected device', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();

    expect(fn () => app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'unknown-device',
        'storage' => '128GB',
        'color' => 'ĐEN',
    ]))->toThrow(InvalidPkdDeviceSelectionException::class);

    $this->assertDatabaseCount('trade_in_orders', 0);
});

it('does not create an order when PKD mock data is unavailable', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    config(['services.pkd.mock_catalog_path' => storage_path('app/pkd/mock/missing.json')]);

    expect(fn () => app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
    ]))->toThrow(PkdMockDataUnavailableException::class);

    $this->assertDatabaseCount('trade_in_orders', 0);
});

it('returns the existing order for a matching idempotency key', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    Event::fake([TradeInOrderCreated::class]);
    $attributes = [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'idempotency_key' => 'task10-idempotent-1',
    ];

    $service = app(TradeInOrderService::class);
    $firstOrder = $service->create($staff, $attributes);
    $replayedOrder = $service->create($staff, $attributes);

    expect($replayedOrder->is($firstOrder))->toBeTrue()
        ->and(TradeInOrder::query()->count())->toBe(1)
        ->and(TradeInStatusLog::query()->where('order_id', $firstOrder->id)->count())->toBe(1);

    Event::assertDispatchedTimes(TradeInOrderCreated::class, 1);
});

it('rejects reuse of an idempotency key for a different payload', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    $service = app(TradeInOrderService::class);
    $attributes = [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'idempotency_key' => 'task10-conflict-1',
    ];
    $service->create($staff, $attributes);

    expect(fn () => $service->create($staff, [...$attributes, 'color' => 'Màu không tồn tại']))
        ->toThrow(IdempotencyKeyConflictException::class);

    $this->assertDatabaseCount('trade_in_orders', 1);
});
