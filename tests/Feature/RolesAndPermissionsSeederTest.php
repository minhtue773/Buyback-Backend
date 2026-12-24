<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('seeds the expected permission matrix idempotently without assigning existing users', function () {
    $existingUser = User::factory()->create();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $roles = Role::query()->with('permissions')->get()->keyBy('name');

    expect($roles)->toHaveCount(3)
        ->and($roles['admin']->permissions)->toHaveCount(17)
        ->and($roles['manager']->permissions->pluck('name')->all())->toContain('trade_in.support_price')
        ->and($roles['manager']->permissions->pluck('name')->all())->toContain('trade_in.view_all')
        ->and($roles['manager']->permissions->pluck('name')->all())->not->toContain('settings.manage')
        ->and($roles['staff']->permissions->pluck('name')->all())->toContain('trade_in.create')
        ->and($roles['staff']->permissions->pluck('name')->all())->toContain('trade_in.quote_customer')
        ->and($roles['staff']->permissions->pluck('name')->all())->not->toContain('trade_in.view_all')
        ->and($roles['staff']->permissions->pluck('name')->all())->not->toContain('trade_in.support_price')
        ->and($existingUser->fresh()->role_id)->toBeNull();
});

it('creates the first administrator through hidden password prompts', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->artisan('mtbuyback:create-admin')
        ->expectsQuestion('Tên quản trị viên', 'Initial Admin')
        ->expectsQuestion('Email', 'admin@example.test')
        ->expectsQuestion('Mật khẩu (tối thiểu 12 ký tự)', 'safe-password-123')
        ->expectsQuestion('Nhập lại mật khẩu', 'safe-password-123')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

    expect($admin->role->name)->toBe('admin')
        ->and(Hash::check('safe-password-123', $admin->password))->toBeTrue();
});

it('does not create a second initial administrator', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->role()->associate(Role::query()->where('name', 'admin')->firstOrFail());
    $admin->save();

    $this->artisan('mtbuyback:create-admin')
        ->expectsQuestion('Tên quản trị viên', 'Another Admin')
        ->expectsQuestion('Email', 'another-admin@example.test')
        ->expectsQuestion('Mật khẩu (tối thiểu 12 ký tự)', 'safe-password-456')
        ->expectsQuestion('Nhập lại mật khẩu', 'safe-password-456')
        ->assertFailed();

    expect(User::query()->whereHas('role', fn ($query) => $query->where('name', 'admin'))->count())->toBe(1);
});
