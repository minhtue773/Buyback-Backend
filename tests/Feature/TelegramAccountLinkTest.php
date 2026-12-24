<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Services\TelegramAccountLinkService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function telegramLinkUser(string $role = 'staff', bool $active = true): User
{
    $user = User::factory()->create(['is_active' => $active]);
    $user->role()->associate(Role::query()->where('name', $role)->firstOrFail());
    $user->save();

    return $user;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('creates an unverified Telegram link request for an active employee', function () {
    $staff = telegramLinkUser();
    Sanctum::actingAs($staff);

    $this->postJson('/api/telegram/link-requests', [
        'telegram_user_id' => '1234567890123',
        'username' => 'staff_handle',
    ])->assertAccepted()
        ->assertJsonPath('data.telegram_user_id', '1234567890123')
        ->assertJsonPath('data.is_verified', false)
        ->assertJsonPath('data.linked_at', null);

    $account = TelegramAccount::query()->firstOrFail();
    expect($account->user_id)->toBe($staff->id)
        ->and($account->telegram_user_id)->toBe('1234567890123')
        ->and(AuditLog::query()->where('action', 'telegram.account_link_requested')->exists())->toBeTrue();
});

it('prevents duplicate Telegram IDs and duplicate employee links', function () {
    $firstStaff = telegramLinkUser();
    $secondStaff = telegramLinkUser();
    $service = app(TelegramAccountLinkService::class);
    $service->requestLink($firstStaff, '123456789');

    expect(fn () => $service->requestLink($secondStaff, '123456789'))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->requestLink($firstStaff, '987654321'))
        ->toThrow(ValidationException::class);

    expect(TelegramAccount::query()->count())->toBe(1);
});

it('does not let inactive employees request a Telegram link', function () {
    $inactive = telegramLinkUser(active: false);

    expect(fn () => app(TelegramAccountLinkService::class)->requestLink($inactive, '123456789'))
        ->toThrow(AuthorizationException::class);
    Sanctum::actingAs($inactive);
    $this->postJson('/api/telegram/link-requests', ['telegram_user_id' => '123456789'])
        ->assertForbidden();
});

it('requires admin approval and activates only verified links for active employees', function () {
    $staff = telegramLinkUser();
    $pending = app(TelegramAccountLinkService::class)->requestLink($staff, '123456789');
    expect($pending->is_verified)->toBeFalse()
        ->and($pending->linked_at)->toBeNull()
        ->and($pending->isUsableForManagement())->toBeFalse();

    $manager = telegramLinkUser('manager');
    expect(fn () => app(TelegramAccountLinkService::class)->approve($manager, $pending))
        ->toThrow(AuthorizationException::class);

    $admin = telegramLinkUser('admin');
    Sanctum::actingAs($admin);
    $this->getJson('/api/telegram/link-requests')
        ->assertOk()->assertJsonPath('data.0.is_verified', false);
    $this->postJson("/api/telegram/link-requests/{$pending->id}/approve")
        ->assertOk()->assertJsonPath('data.is_verified', true)
        ->assertJsonPath('data.user.is_active', true);

    $verified = $pending->fresh();
    expect($verified->is_verified)->toBeTrue()
        ->and($verified->linked_at)->not->toBeNull()
        ->and($verified->isUsableForManagement())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'telegram.account_link_approved']);
});

it('refuses approval if the employee became inactive and does not approve twice', function () {
    $admin = telegramLinkUser('admin');
    $staff = telegramLinkUser();
    $pending = app(TelegramAccountLinkService::class)->requestLink($staff, '123456789');
    $staff->is_active = false;
    $staff->save();

    expect(fn () => app(TelegramAccountLinkService::class)->approve($admin, $pending))
        ->toThrow(ValidationException::class);

    $staff->is_active = true;
    $staff->save();
    $verified = app(TelegramAccountLinkService::class)->approve($admin, $pending);
    expect($verified->is_verified)->toBeTrue();
    expect(fn () => app(TelegramAccountLinkService::class)->approve($admin, $verified))
        ->toThrow(ValidationException::class);
});
