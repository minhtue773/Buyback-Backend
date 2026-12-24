<?php

use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\TradeInStatusLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function apiUserWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->role()->associate(Role::query()->where('name', $role)->firstOrFail());
    $user->save();

    return $user;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('returns the current user through a safe resource', function () {
    $staff = apiUserWithRole('staff');
    Sanctum::actingAs($staff);

    $this->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $staff->id)
        ->assertJsonPath('data.user.role.name', 'staff')
        ->assertJsonPath('data.user.permissions.0', 'dashboard.view')
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.remember_token');
});

it('creates an order from the PKD mock and refuses client supplied pricing fields', function () {
    $staff = apiUserWithRole('staff');
    Sanctum::actingAs($staff);

    $this->postJson('/api/trade-in-orders', [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'customer_name' => 'Khách API',
    ])->assertCreated()
        ->assertJsonPath('data.customer.name', 'Khách API')
        ->assertJsonPath('data.pricing.quoted_price', 14590000)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.quote_snapshot')
        ->assertJsonMissingPath('data.created_by');

    $this->postJson('/api/trade-in-orders', [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'quoted_price' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('quoted_price');

    $this->assertDatabaseCount('trade_in_orders', 1);
});

it('filters and paginates only orders visible to the current user', function () {
    $staff = apiUserWithRole('staff');
    $otherStaff = apiUserWithRole('staff');
    TradeInOrder::factory()->for($staff, 'creator')->create(['customer_name' => 'Visible Target']);
    TradeInOrder::factory()->for($otherStaff, 'creator')->create(['customer_name' => 'Hidden Target']);
    Sanctum::actingAs($staff);

    $this->getJson('/api/trade-in-orders?search=Visible&per_page=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.customer.name', 'Visible Target');
});

it('shows details and histories only to users who can view the order', function () {
    $staff = apiUserWithRole('staff');
    $otherStaff = apiUserWithRole('staff');
    $order = TradeInOrder::factory()->for($staff, 'creator')->create();
    TradeInStatusLog::factory()->for($order, 'order')->create(['actor_id' => $staff->id]);
    Sanctum::actingAs($staff);

    $this->getJson("/api/trade-in-orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.order_code', $order->order_code)
        ->assertJsonCount(1, 'data.status_history');
    $this->getJson("/api/trade-in-orders/{$order->id}/status-history")
        ->assertOk()->assertJsonPath('data.0.actor.name', $staff->name);

    Sanctum::actingAs($otherStaff);
    $this->getJson("/api/trade-in-orders/{$order->id}")->assertForbidden();
});

it('updates allowed fields and rejects sensitive order fields', function () {
    $staff = apiUserWithRole('staff');
    $order = TradeInOrder::factory()->for($staff, 'creator')->create();
    Sanctum::actingAs($staff);

    $this->patchJson("/api/trade-in-orders/{$order->id}", ['customer_phone' => '0901234567'])
        ->assertOk()->assertJsonPath('data.customer.phone', '0901234567');
    $this->patchJson("/api/trade-in-orders/{$order->id}", ['final_price' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('final_price');
});

it('runs support, quote, response and completion through dedicated endpoints', function () {
    $manager = apiUserWithRole('manager');
    $order = TradeInOrder::factory()->for($manager, 'creator')->create(['quoted_price' => 15000000]);
    Sanctum::actingAs($manager);

    $this->postJson("/api/trade-in-orders/{$order->id}/support-price", [
        'supported_price' => 12000000,
        'support_note' => 'Đã duyệt',
    ])->assertOk()->assertJsonPath('data.pricing.supported_price', 12000000);
    $this->getJson("/api/trade-in-orders/{$order->id}/price-support-history")
        ->assertOk()->assertJsonPath('data.0.quoted_price', 15000000);

    $this->postJson("/api/trade-in-orders/{$order->id}/quote-customer")
        ->assertOk()->assertJsonPath('data.status', 'waiting_customer');
    $this->putJson("/api/trade-in-orders/{$order->id}/customer-response", ['response' => 'accepted'])
        ->assertOk()->assertJsonPath('data.status', 'customer_accepted');
    $this->postJson("/api/trade-in-orders/{$order->id}/complete", ['final_price' => 11000000])
        ->assertOk()->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.pricing.final_price', 11000000);

    expect(TradeInPriceSupportLog::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and(TradeInStatusLog::query()->where('order_id', $order->id)->count())->toBe(4);
});

it('blocks support-price for staff and validates cancellation reason', function () {
    $staff = apiUserWithRole('staff');
    $order = TradeInOrder::factory()->for($staff, 'creator')->create();
    Sanctum::actingAs($staff);

    $this->postJson("/api/trade-in-orders/{$order->id}/support-price", ['supported_price' => 1000000])
        ->assertForbidden();

    Sanctum::actingAs(apiUserWithRole('manager'));
    $this->postJson("/api/trade-in-orders/{$order->id}/cancel", ['reason' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
});
