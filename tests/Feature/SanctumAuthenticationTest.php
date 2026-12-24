<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

it('returns 401 when the current user endpoint has no token', function () {
    $this->getJson('/api/auth/me')->assertUnauthorized();
});

it('issues a Sanctum token and returns the authenticated user', function () {
    $user = User::factory()->create([
        'email' => 'staff@example.com',
        'password' => 'secret-password',
    ]);

    $loginResponse = $this->postJson('/api/auth/login', [
        'email' => 'staff@example.com',
        'password' => 'secret-password',
    ]);

    $loginResponse->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.token_type', 'Bearer');

    $this->withToken($loginResponse->json('data.access_token'))
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);
});

it('rejects incorrect credentials with a validation response', function () {
    User::factory()->create([
        'email' => 'staff@example.com',
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => 'staff@example.com',
        'password' => 'incorrect-password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('revokes the current token when the user logs out', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);
    Auth::forgetGuards();

    $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
});
