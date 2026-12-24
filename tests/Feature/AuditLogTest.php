<?php

use App\Enums\CustomerResponse;
use App\Enums\TradeInOrderStatus;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TradeInOrder;
use App\Models\User;
use App\Services\RoleAccessService;
use App\Services\TradeInOrderService;
use App\Services\TradeInOrderUpdateService;
use App\Services\TradeInPriceSupportService;
use App\Services\TradeInStatusService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function auditActor(string $role): User
{
    $user = User::factory()->create();
    $user->role()->associate(Role::query()->where('name', $role)->firstOrFail());
    $user->save();

    return $user;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('records order creation and updates without copying customer or secret values', function () {
    $staff = auditActor('staff');
    Event::fake();
    $order = app(TradeInOrderService::class)->create($staff, [
        'pkd_device_id' => 'iphone-cu-iphone-15-vn-99',
        'storage' => '128GB',
        'color' => 'ĐEN',
        'customer_name' => 'Sensitive Customer Name',
        'customer_phone' => '0901234567',
        'imei' => '123456789012345',
        'idempotency_key' => 'secret-idempotency-key',
    ]);

    app(TradeInOrderUpdateService::class)->update($staff, $order, [
        'customer_phone' => '0909999999',
        'internal_note' => 'private note body',
    ]);

    $created = AuditLog::query()->where('action', 'trade_in.created')->firstOrFail();
    $updated = AuditLog::query()->where('action', 'trade_in.updated')->firstOrFail();
    expect($created->actor_id)->toBe($staff->id)
        ->and($created->subject_type)->toBe(TradeInOrder::class)
        ->and($created->subject_id)->toBe($order->id)
        ->and($created->new_values)->toMatchArray(['order_code' => $order->order_code, 'status' => 'pending'])
        ->and($created->new_values)->toMatchArray(['quoted_price' => $order->quoted_price])
        ->and($updated->new_values)->toBe(['changed_fields' => ['customer_phone', 'internal_note']]);

    $serialized = json_encode(AuditLog::query()->get()->toArray());
    expect($serialized)->not->toContain('Sensitive Customer Name')
        ->and($serialized)->not->toContain('0901234567')
        ->and($serialized)->not->toContain('123456789012345')
        ->and($serialized)->not->toContain('secret-idempotency-key')
        ->and($serialized)->not->toContain('private note body');
});

it('records price support, customer reporting, status changes, completion and cancellation', function () {
    $manager = auditActor('manager');
    $supported = TradeInOrder::factory()->for($manager, 'creator')->create([
        'status' => TradeInOrderStatus::Pending,
        'quoted_price' => 15000000,
    ]);
    $service = app(TradeInPriceSupportService::class);
    $service->support($manager, $supported, 12000000, 'private support note');
    app(TradeInStatusService::class)->markCustomerQuoted($manager, $supported->fresh());
    app(TradeInStatusService::class)->updateCustomerResponse($manager, $supported->fresh(), CustomerResponse::Accepted);
    app(TradeInStatusService::class)->complete($manager, $supported->fresh(), 11000000);

    $cancelled = TradeInOrder::factory()->for($manager, 'creator')->create();
    app(TradeInStatusService::class)->cancel($manager, $cancelled, 'private cancellation reason');

    $actions = AuditLog::query()->pluck('action')->all();
    expect($actions)->toContain(
        'trade_in.price_supported',
        'trade_in.customer_quoted',
        'trade_in.customer_response_updated',
        'trade_in.completed',
        'trade_in.cancelled',
        'trade_in.status_changed',
    );
    $supportLog = AuditLog::query()->where('action', 'trade_in.price_supported')->firstOrFail();
    $completionLog = AuditLog::query()->where('action', 'trade_in.completed')->firstOrFail();
    expect($supportLog->old_values['supported_price'])->toBeNull()
        ->and($supportLog->new_values)->toMatchArray([
            'supported_price' => 12000000,
            'quoted_price' => 15000000,
        ])
        ->and($completionLog->new_values)->toMatchArray([
            'status' => 'completed',
            'final_price' => 11000000,
        ]);

    $serialized = json_encode(AuditLog::query()->get()->toArray());
    expect($serialized)->not->toContain('private support note')
        ->and($serialized)->not->toContain('private cancellation reason');
});

it('audits role permission and user role changes', function () {
    $admin = auditActor('admin');
    $role = Role::query()->where('name', 'staff')->firstOrFail();
    $permissions = Permission::query()->whereIn('name', ['trade_in.view', 'trade_in.create'])->pluck('id')->all();
    app(RoleAccessService::class)->syncPermissions($admin, $role, $permissions);

    $target = auditActor('staff');
    $managerRole = Role::query()->where('name', 'manager')->firstOrFail();
    app(RoleAccessService::class)->assignRole($admin, $target, $managerRole);

    expect(AuditLog::query()->where('action', 'role.permissions_updated')->firstOrFail()->new_values['permissions'])
        ->toBe(['trade_in.create', 'trade_in.view'])
        ->and(AuditLog::query()->where('action', 'user.role_assigned')->firstOrFail()->new_values['role'])
        ->toBe('manager');
});

it('rejects updates and deletes of existing audit records', function () {
    $actor = auditActor('admin');
    $audit = AuditLog::query()->create([
        'actor_id' => $actor->id,
        'subject_type' => User::class,
        'subject_id' => $actor->id,
        'action' => 'test.created',
        'new_values' => ['name' => 'safe'],
        'created_at' => now(),
    ]);

    expect(fn () => $audit->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $audit->delete())->toThrow(LogicException::class);
});
