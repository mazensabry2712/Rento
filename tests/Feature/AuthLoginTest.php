<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('authenticates a user and issues a seven day token by default', function () {
    $user = User::factory()->create([
        'email' => 'login@example.com',
        'password' => 'SecurePass123',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'LOGIN@example.com',
        'password' => 'SecurePass123',
        'device_name' => 'Pixel phone',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.role', 'tenant')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonMissingPath('data.user.national_id')
        ->assertJsonPath('data.user.status', 'approved');

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $token = $user->tokens()->firstOrFail();

    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and($token->name)->toBe('Pixel phone')
        ->and($token->expires_at->toDateString())->toBe(now()->addDays(7)->toDateString());
});

it('issues a thirty day token when remember me is enabled', function () {
    $user = User::factory()->create([
        'email' => 'remember@example.com',
        'password' => 'SecurePass123',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'remember@example.com',
        'password' => 'SecurePass123',
        'remember_me' => true,
    ])->assertOk();

    $token = $user->tokens()->firstOrFail();

    expect($token->expires_at->toDateString())->toBe(now()->addDays(30)->toDateString());
});

it('returns 401 when login credentials are incorrect', function () {
    $user = User::factory()->create([
        'email' => 'wrong-password@example.com',
        'password' => 'SecurePass123',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'IncorrectPass123',
    ]);

    $response->assertUnauthorized();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('returns the authenticated user from the me endpoint', function () {
    $user = User::factory()->create([
        'email' => 'me@example.com',
    ]);
    $token = $user->createToken('test-device');

    $response = $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me');

    $response
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.email', 'me@example.com')
        ->assertJsonMissingPath('data.user.national_id')
        ->assertJsonMissingPath('data.user.password');
});

it('returns 401 from the me endpoint without a valid token', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('revokes the current token when the user logs out', function () {
    $user = User::factory()->create();
    $token = $user->createToken('logout-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});

it('returns 401 when a revoked bearer token is used', function () {
    $user = User::factory()->create();
    $token = $user->createToken('revoked-device');

    $token->accessToken->delete();

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

it('does not allow pending users to log in or issue tokens', function () {
    $user = User::factory()->create([
        'email' => 'pending@example.com',
        'password' => 'SecurePass123',
        'status' => 'pending',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'pending@example.com',
        'password' => 'SecurePass123',
    ])->assertForbidden()
        ->assertJsonPath('code', 'account_pending')
        ->assertJsonPath('data.status', 'pending');

    $this->assertDatabaseCount('personal_access_tokens', 0);
    expect($user->fresh()->last_login_at)->toBeNull();
});

it('does not allow blocked users to log in', function () {
    User::factory()->create([
        'email' => 'blocked@example.com',
        'password' => 'SecurePass123',
        'status' => 'blocked',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'blocked@example.com',
        'password' => 'SecurePass123',
    ])->assertForbidden()
        ->assertJsonPath('code', 'account_blocked')
        ->assertJsonPath('data.status', 'blocked');

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

