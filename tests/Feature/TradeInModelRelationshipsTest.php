<?php

use App\Models\NotificationLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelegramAccount;
use App\Models\TelegramCallbackLog;
use App\Models\TelegramPendingAction;
use App\Models\TradeInNote;
use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\TradeInStatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('connects roles, permissions, users, and telegram accounts', function () {
    $role = Role::factory()->create();
    $permission = Permission::factory()->create();
    $user = User::factory()->create();

    $role->permissions()->attach($permission);
    $user->role()->associate($role);
    $user->save();
    $telegramAccount = TelegramAccount::factory()->for($user)->create();

    expect($user->fresh()->role->is($role))->toBeTrue()
        ->and($role->fresh()->permissions->sole()->is($permission))->toBeTrue()
        ->and($role->fresh()->users->sole()->is($user))->toBeTrue()
        ->and($telegramAccount->fresh()->user->is($user))->toBeTrue()
        ->and($user->fresh()->telegramAccount->is($telegramAccount))->toBeTrue();
});

it('loads trade-in order ownership and history through relationships', function () {
    $creator = User::factory()->create();
    $assignee = User::factory()->create();
    $supporter = User::factory()->create();
    $order = TradeInOrder::factory()
        ->for($creator, 'creator')
        ->for($assignee, 'assignee')
        ->create();

    $statusLog = TradeInStatusLog::factory()->for($order, 'order')->for($creator, 'actor')->create();
    $note = TradeInNote::factory()->for($order, 'order')->for($creator, 'user')->create();
    $priceSupportLog = TradeInPriceSupportLog::factory()
        ->for($order, 'order')
        ->for($supporter, 'supporter')
        ->create();
    $telegramAccount = TelegramAccount::factory()->for($creator)->create();
    $pendingAction = TelegramPendingAction::factory()
        ->for($order, 'order')
        ->create(['telegram_user_id' => $telegramAccount->telegram_user_id]);
    $callbackLog = TelegramCallbackLog::factory()
        ->for($order, 'order')
        ->create(['telegram_user_id' => $telegramAccount->telegram_user_id]);
    $notificationLog = NotificationLog::factory()->for($order, 'order')->create();

    $loadedOrder = TradeInOrder::query()
        ->with([
            'creator', 'assignee', 'statusLogs.actor', 'notes.user', 'priceSupportLogs.supporter',
            'pendingTelegramActions', 'telegramCallbackLogs', 'notificationLogs',
        ])
        ->findOrFail($order->id);

    expect($loadedOrder->creator->is($creator))->toBeTrue()
        ->and($loadedOrder->assignee->is($assignee))->toBeTrue()
        ->and($loadedOrder->statusLogs->sole()->is($statusLog))->toBeTrue()
        ->and($loadedOrder->statusLogs->sole()->actor->is($creator))->toBeTrue()
        ->and($loadedOrder->notes->sole()->is($note))->toBeTrue()
        ->and($loadedOrder->priceSupportLogs->sole()->is($priceSupportLog))->toBeTrue()
        ->and($loadedOrder->priceSupportLogs->sole()->supporter->is($supporter))->toBeTrue()
        ->and($loadedOrder->pendingTelegramActions->sole()->is($pendingAction))->toBeTrue()
        ->and($loadedOrder->telegramCallbackLogs->sole()->is($callbackLog))->toBeTrue()
        ->and($loadedOrder->notificationLogs->sole()->is($notificationLog))->toBeTrue()
        ->and($callbackLog->fresh()->order->is($order))->toBeTrue()
        ->and($telegramAccount->pendingActions->sole()->is($pendingAction))->toBeTrue()
        ->and($telegramAccount->callbackLogs->sole()->is($callbackLog))->toBeTrue()
        ->and($loadedOrder->quote_snapshot)->toBeArray()
        ->and($loadedOrder->quoted_at)->toBeInstanceOf(DateTimeInterface::class)
        ->and($loadedOrder->quoted_price)->toBeInt();
});
