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

it('filters users by gender, governorate and registration date range', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $matching = User::factory()->create([
        'full_name' => 'Matching RENTO User',
        'gender' => 'female',
        'governorate' => 'Asyut',
        'created_at' => now()->subDays(2),
    ]);
    User::factory()->create([
        'gender' => 'male',
        'governorate' => 'Asyut',
        'created_at' => now()->subDays(2),
    ]);
    User::factory()->create([
        'gender' => 'female',
        'governorate' => 'Cairo',
        'created_at' => now()->subDays(2),
    ]);
    User::factory()->create([
        'gender' => 'female',
        'governorate' => 'Asyut',
        'created_at' => now()->subDays(10),
    ]);

    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all&gender=female&governorate=Asyut&from='.now()->subDays(3)->toDateString().'&to='.now()->toDateString())
        ->assertOk()
        ->assertJsonFragment(['id' => $matching->id])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1);
});

it('supports searching for a user by their exact numeric id', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $target = User::factory()->create(['full_name' => 'Exact ID Search Target']);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all&search='.$target->id)
        ->assertOk()
        ->assertJsonPath('data.0.id', $target->id);
});

it('returns accurate account summary counts without including administrators', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    User::factory()->create(['status' => 'pending']);
    User::factory()->create(['status' => 'approved']);
    User::factory()->create(['status' => 'approved']);
    User::factory()->create(['status' => 'blocked']);

    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all')
        ->assertOk()
        ->assertJsonPath('summary.total', 4)
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.approved', 2)
        ->assertJsonPath('summary.blocked', 1);
});

it('returns full non-sensitive account details for the user detail view', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $student = User::factory()->student()->create([
        'gender' => 'female',
        'governorate' => 'Asyut',
        'status' => 'approved',
        'last_login_at' => now()->subHour(),
        'status_changed_at' => now()->subDays(2),
        'status_changed_by_admin_id' => $admin->id,
        'blocked_reason' => null,
    ]);
    $student->studentProfile()->create([
        'college' => 'كلية الهندسة',
        'verification_status' => 'approved',
        'verified_at' => now()->subDay(),
    ]);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users/'.$student->id)
        ->assertOk()
        ->assertJsonPath('data.user.gender', 'female')
        ->assertJsonPath('data.user.governorate', 'أسيوط')
        ->assertJsonPath('data.user.student_profile.college', 'كلية الهندسة')
        ->assertJsonPath('data.user.student_profile.verification_status', 'approved')
        ->assertJsonPath('data.user.last_login_at', $student->last_login_at->toISOString())
        ->assertJsonPath('data.blocked_reason', null)
        ->assertJsonPath('data.status_changed_by_admin_id', $admin->id)
        ->assertJsonPath('data.status_changed_by_admin.full_name', $admin->full_name)
        ->assertJsonMissingPath('data.user.national_id')
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.student_profile.smoking_status');
});

it('allows administrators to block a pending account with a reason', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $pending = User::factory()->create(['status' => 'pending']);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/admin/users/'.$pending->id.'/block', [
            'reason' => 'Registration details require manual review.',
        ])
        ->assertOk()
        ->assertJsonPath('data.user.status', 'blocked');

    expect($pending->fresh()->blocked_reason)->toBe('Registration details require manual review.');
});

it('reactivates blocked accounts and clears their previous block reason', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $blocked = User::factory()->create([
        'status' => 'blocked',
        'blocked_reason' => 'Previous registration issue.',
    ]);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/admin/users/'.$blocked->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.user.status', 'approved');

    expect($blocked->fresh()->status)->toBe('approved')
        ->and($blocked->fresh()->blocked_reason)->toBeNull()
        ->and($blocked->fresh()->status_changed_by_admin_id)->toBe($admin->id);
});

it('matches legacy Arabic governorate values when filtering users by canonical governorate', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $legacyUser = User::factory()->create([
        'governorate' => 'أسيوط',
        'status' => 'approved',
    ]);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/admin/users?status=all&governorate=Asyut')
        ->assertOk()
        ->assertJsonFragment(['id' => $legacyUser->id])
        ->assertJsonPath('meta.total', 1);
});
