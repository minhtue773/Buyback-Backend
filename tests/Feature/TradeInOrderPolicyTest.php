<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('limits staff to orders they created or were assigned', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $staffRole = Role::query()->where('name', 'staff')->firstOrFail();
    $staff = User::factory()->create();
    $staff->role()->associate($staffRole);
    $staff->save();

    $anotherUser = User::factory()->create();
    $createdOrder = TradeInOrder::factory()->for($staff, 'creator')->create();
    $assignedOrder = TradeInOrder::factory()->for($staff, 'assignee')->create();
    $unrelatedOrder = TradeInOrder::factory()
        ->for($anotherUser, 'creator')
        ->for($anotherUser, 'assignee')
        ->create();

    expect(Gate::forUser($staff)->allows('view', $createdOrder))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('view', $assignedOrder))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('view', $unrelatedOrder))->toBeFalse()
        ->and(TradeInOrder::query()->visibleTo($staff)->pluck('id')->all())
        ->toContain($createdOrder->id, $assignedOrder->id)
        ->not->toContain($unrelatedOrder->id)
        ->and(Gate::forUser($staff)->allows('update', $createdOrder))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('cancel', $createdOrder))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('supportPrice', $createdOrder))->toBeFalse();
});

it('allows managers and admins to view all orders and support prices', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $order = TradeInOrder::factory()->create();

    foreach (['manager', 'admin'] as $roleName) {
        $user = User::factory()->create();
        $user->role()->associate(Role::query()->where('name', $roleName)->firstOrFail());
        $user->save();

        expect(Gate::forUser($user)->allows('view', $order))->toBeTrue()
            ->and(Gate::forUser($user)->allows('supportPrice', $order))->toBeTrue()
            ->and(Gate::forUser($user)->allows('complete', $order))->toBeTrue()
            ->and(TradeInOrder::query()->visibleTo($user)->pluck('id')->all())->toContain($order->id)
            ->and(Gate::forUser($user)->allows('delete', $order))->toBeFalse();
    }
});

it('denies users without the required permission and inactive users', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $order = TradeInOrder::factory()->create();
    $unassignedUser = User::factory()->create();
    $inactiveManager = User::factory()->create();
    $inactiveManager->role()->associate(Role::query()->where('name', 'manager')->firstOrFail());
    $inactiveManager->forceFill(['is_active' => false])->save();

    expect(Gate::forUser($unassignedUser)->allows('viewAny', TradeInOrder::class))->toBeFalse()
        ->and(Gate::forUser($inactiveManager)->allows('supportPrice', $order))->toBeFalse()
        ->and(Gate::forUser($inactiveManager)->allows('create', TradeInOrder::class))->toBeFalse();
});

it('returns 403 when the permission middleware rejects the current user', function () {
    Route::get('/api/test/support-price-authorization', fn () => response()->json(['ok' => true]))
        ->middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:trade_in.support_price']);

    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->role()->associate(Role::query()->where('name', 'staff')->firstOrFail());
    $staff->save();
    Sanctum::actingAs($staff);

    $this->getJson('/api/test/support-price-authorization')->assertForbidden();
});

it('blocks inactive accounts from authenticated API endpoints', function () {
    $inactiveUser = User::factory()->create();
    $inactiveUser->forceFill(['is_active' => false])->save();
    $token = $inactiveUser->createToken('inactive-user')->plainTextToken;

    $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
});

it('blocks inactive accounts from logging in', function () {
    $inactiveUser = User::factory()->create(['password' => 'safe-password-123']);
    $inactiveUser->forceFill(['is_active' => false])->save();

    $this->postJson('/api/auth/login', [
        'email' => $inactiveUser->email,
        'password' => 'safe-password-123',
    ])->assertForbidden();
});
