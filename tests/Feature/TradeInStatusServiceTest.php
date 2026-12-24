<?php

use App\Enums\CustomerResponse;
use App\Enums\TradeInOrderStatus;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\TradeInStatusLog;
use App\Models\User;
use App\Services\TradeInStatusService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function userWithStatusTestRole(string $roleName): User
{
    $user = User::factory()->create();
    $user->role()->associate(Role::query()->where('name', $roleName)->firstOrFail());
    $user->save();

    return $user;
}

it('records a valid supported price, customer response, and completion lifecycle', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = userWithStatusTestRole('staff');
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()
        ->for($staff, 'creator')
        ->for($staff, 'assignee')
        ->create();
    $order->update([
        'supported_price' => 12000000,
        'supported_by' => $manager->id,
        'supported_at' => now(),
    ]);
    $service = app(TradeInStatusService::class);

    $supportedOrder = $service->markPriceSupported($manager, $order);
    $quotedOrder = $service->markCustomerQuoted($staff, $supportedOrder);
    $acceptedOrder = $service->updateCustomerResponse(
        $staff,
        $quotedOrder,
        CustomerResponse::Accepted,
        'Khách đồng ý giá.',
    );
    $completedOrder = $service->complete($manager, $acceptedOrder, 11800000);

    expect($completedOrder->status)->toBe(TradeInOrderStatus::Completed)
        ->and($completedOrder->customer_response)->toBe(CustomerResponse::Accepted)
        ->and($completedOrder->customer_quoted_at)->not->toBeNull()
        ->and($completedOrder->customer_responded_at)->not->toBeNull()
        ->and($completedOrder->customer_response_note)->toBe('Khách đồng ý giá.')
        ->and($completedOrder->final_price)->toBe(11800000)
        ->and($completedOrder->completed_at)->not->toBeNull()
        ->and($completedOrder->quoted_price)->toBe($order->quoted_price);

    $statusHistory = TradeInStatusLog::query()
        ->where('order_id', $order->id)
        ->orderBy('id')
        ->pluck('to_status')
        ->map(fn (TradeInOrderStatus $status): TradeInOrderStatus => $status)
        ->all();

    expect($statusHistory)
        ->toBe([
            TradeInOrderStatus::PriceSupported,
            TradeInOrderStatus::WaitingCustomer,
            TradeInOrderStatus::CustomerAccepted,
            TradeInOrderStatus::Completed,
        ]);
});

it('stores negotiating customer response without changing the order status', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = userWithStatusTestRole('staff');
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()
        ->for($staff, 'creator')
        ->for($staff, 'assignee')
        ->create(['status' => TradeInOrderStatus::WaitingCustomer]);
    $order->update(['supported_price' => 12000000, 'supported_by' => $manager->id]);

    $updatedOrder = app(TradeInStatusService::class)->updateCustomerResponse(
        $staff,
        $order,
        CustomerResponse::Negotiating,
        'Khách đang thương lượng.',
    );

    expect($updatedOrder->customer_response)->toBe(CustomerResponse::Negotiating)
        ->and($updatedOrder->status)->toBe(TradeInOrderStatus::WaitingCustomer)
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('requires an accepted customer response before completing an order', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()->create();

    expect(fn () => app(TradeInStatusService::class)->complete($manager, $order, 10000000))
        ->toThrow(ValidationException::class);

    expect($order->fresh()->status)->toBe(TradeInOrderStatus::Pending)
        ->and($order->fresh()->final_price)->toBeNull()
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('cancels an eligible order with a reason and status history', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()->create();

    $cancelledOrder = app(TradeInStatusService::class)->cancel($manager, $order, 'Khách không tiếp tục giao dịch.');

    expect($cancelledOrder->status)->toBe(TradeInOrderStatus::Cancelled)
        ->and($cancelledOrder->cancellation_reason)->toBe('Khách không tiếp tục giao dịch.')
        ->and($cancelledOrder->cancelled_at)->not->toBeNull();

    $this->assertDatabaseHas('trade_in_status_logs', [
        'order_id' => $order->id,
        'from_status' => TradeInOrderStatus::Pending->value,
        'to_status' => TradeInOrderStatus::Cancelled->value,
    ]);
});

it('rejects cancellation without a reason', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()->create();

    expect(fn () => app(TradeInStatusService::class)->cancel($manager, $order, ''))
        ->toThrow(ValidationException::class);

    expect($order->fresh()->status)->toBe(TradeInOrderStatus::Pending)
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('requires a supported price before moving to price supported', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $manager = userWithStatusTestRole('manager');
    $order = TradeInOrder::factory()->create();

    expect(fn () => app(TradeInStatusService::class)->markPriceSupported($manager, $order))
        ->toThrow(ValidationException::class);

    expect($order->fresh()->status)->toBe(TradeInOrderStatus::Pending)
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(0);
});
