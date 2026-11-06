<?php

use App\Models\User;
use App\Models\UserFcmToken;
use App\Services\FcmDeviceTokenManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function fcmLoginPayload(User $user, array $overrides = []): array
{
    return array_merge([
        'email' => $user->email,
        'password' => 'SecurePass123',
    ], $overrides);
}

it('keeps the legacy login response unchanged when no FCM token is sent', function () {
    $user = User::factory()->create([
        'email' => 'legacy-login@example.com',
        'password' => 'SecurePass123',
    ]);

    $this->postJson('/api/v1/auth/login', fcmLoginPayload($user))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonMissingPath('data.fcm_token');

    $this->assertDatabaseCount('user_fcm_tokens', 0);
});

it('registers an optional FCM token during login and returns it only when supplied', function () {
    $user = User::factory()->create([
        'email' => 'fcm-login@example.com',
        'password' => 'SecurePass123',
    ]);
    $deviceToken = 'fcm-device-token-for-sms-ark-test-123456';

    $this->postJson('/api/v1/auth/login', fcmLoginPayload($user, [
        'device_name' => 'Android test device',
        'fcm_token' => $deviceToken,
    ]))
        ->assertOk()
        ->assertJsonPath('data.fcm_token', $deviceToken);

    $stored = UserFcmToken::query()->firstOrFail();

    expect($stored->user_id)->toBe($user->id)
        ->and($stored->token)->toBe($deviceToken)
        ->and($stored->device_name)->toBe('Android test device')
        ->and($stored->last_used_at)->not->toBeNull();

    $this->assertDatabaseHas('user_fcm_tokens', [
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $deviceToken),
    ]);

    expect($stored->getRawOriginal('token'))->not->toBe($deviceToken);
});

it('moves a globally unique FCM token to the account that most recently logs in with it', function () {
    $firstUser = User::factory()->create([
        'email' => 'first-fcm-owner@example.com',
        'password' => 'SecurePass123',
    ]);
    $secondUser = User::factory()->create([
        'email' => 'second-fcm-owner@example.com',
        'password' => 'SecurePass123',
    ]);
    $deviceToken = 'one-installation-token';

    $this->postJson('/api/v1/auth/login', fcmLoginPayload($firstUser, ['fcm_token' => $deviceToken]))->assertOk();
    $this->postJson('/api/v1/auth/login', fcmLoginPayload($secondUser, ['fcm_token' => $deviceToken]))->assertOk();

    $this->assertDatabaseCount('user_fcm_tokens', 1);

    $stored = UserFcmToken::query()->firstOrFail();

    expect($stored->user_id)->toBe($secondUser->id)
        ->and($stored->token)->toBe($deviceToken);
});

it('removes only the supplied FCM device token during logout and preserves other devices', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $manager = app(FcmDeviceTokenManager::class);

    $removeThisDevice = 'device-token-to-remove';
    $keepThisDevice = 'device-token-to-keep';
    $otherUsersDevice = 'different-users-device-token';

    $manager->register($user, $removeThisDevice, 'Phone A');
    $manager->register($user, $keepThisDevice, 'Phone B');
    $manager->register($otherUser, $otherUsersDevice, 'Other user phone');

    $sanctumToken = $user->createToken('logout-current-device');

    $this->withToken($sanctumToken->plainTextToken)
        ->postJson('/api/v1/auth/logout', ['fcm_token' => $removeThisDevice])
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('user_fcm_tokens', [
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $removeThisDevice),
    ]);
    $this->assertDatabaseHas('user_fcm_tokens', [
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $keepThisDevice),
    ]);
    $this->assertDatabaseHas('user_fcm_tokens', [
        'user_id' => $otherUser->id,
        'token_hash' => hash('sha256', $otherUsersDevice),
    ]);
    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $sanctumToken->accessToken->id,
    ]);
});

it('keeps registered device tokens when a legacy logout request omits fcm_token', function () {
    $user = User::factory()->create();
    $deviceToken = 'device-token-from-legacy-login';
    app(FcmDeviceTokenManager::class)->register($user, $deviceToken);

    $sanctumToken = $user->createToken('legacy-logout');

    $this->withToken($sanctumToken->plainTextToken)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    $this->assertDatabaseHas('user_fcm_tokens', [
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $deviceToken),
    ]);
});

it('validates malformed FCM token input without issuing a Sanctum token', function () {
    $user = User::factory()->create([
        'email' => 'invalid-fcm@example.com',
        'password' => 'SecurePass123',
    ]);

    $this->postJson('/api/v1/auth/login', fcmLoginPayload($user, [
        'fcm_token' => ['not-a-string'],
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fcm_token');

    $this->assertDatabaseCount('personal_access_tokens', 0);
    $this->assertDatabaseCount('user_fcm_tokens', 0);
});
