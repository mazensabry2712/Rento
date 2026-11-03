<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('lists pending users, approves an account and records its first login', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->create([
        'email' => 'awaiting@example.com',
        'password' => 'SecurePass123',
        'status' => 'pending',
        'last_login_at' => null,
    ]);
    User::factory()->create(['status' => 'approved']);

    $adminToken = $admin->createToken('admin-device');

    $this->withToken($adminToken->plainTextToken)
        ->getJson('/api/v1/admin/users?status=pending')
        ->assertOk()
        ->assertJsonPath('data.0.id', $pending->id)
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.last_login_at', null);

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/users/'.$pending->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.user.status', 'approved');

    $this->postJson('/api/v1/auth/login', [
        'email' => 'awaiting@example.com',
        'password' => 'SecurePass123',
    ])->assertOk()
        ->assertJsonPath('data.user.status', 'approved');

    expect($pending->fresh()->last_login_at)->not->toBeNull()
        ->and($pending->fresh()->status_changed_by_admin_id)->toBe($admin->id);
});

it('blocks an approved account, stores the reason and revokes existing tokens', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $user = User::factory()->create([
        'email' => 'active-user@example.com',
        'status' => 'approved',
    ]);
    $userToken = $user->createToken('user-device');
    $adminToken = $admin->createToken('admin-device');

    $this->withToken($userToken->plainTextToken)
        ->getJson('/api/v1/auth/me')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/users/'.$user->id.'/block', [
            'reason' => 'Account details could not be verified.',
        ])
        ->assertOk()
        ->assertJsonPath('data.user.status', 'blocked');

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $userToken->accessToken->id,
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($userToken->plainTextToken)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();

    expect($user->fresh()->status)->toBe('blocked')
        ->and($user->fresh()->blocked_reason)->toBe('Account details could not be verified.')
        ->and($user->fresh()->status_changed_by_admin_id)->toBe($admin->id);
});

it('allows an administrator to filter users who have or have not logged in', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $loggedIn = User::factory()->create(['last_login_at' => now()]);
    $notLoggedIn = User::factory()->create(['last_login_at' => null]);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all&login_state=entered')
        ->assertOk()
        ->assertJsonFragment(['id' => $loggedIn->id]);

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all&login_state=never_entered')
        ->assertOk()
        ->assertJsonFragment(['id' => $notLoggedIn->id]);
});

