<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(LazilyRefreshDatabase::class);

it('changes the password after checking the current password and revokes other device tokens', function () {
    $user = User::factory()->create([
        'password' => 'CurrentPassword123',
    ]);
    $currentToken = $user->createToken('current-device');
    $user->createToken('other-device');

    $this->withToken($currentToken->plainTextToken)
        ->postJson('/api/v1/auth/password/change', [
            'current_password' => 'CurrentPassword123',
            'new_password' => 'UpdatedPassword456',
            'new_password_confirmation' => 'UpdatedPassword456',
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    $user->refresh();

    expect(Hash::check('UpdatedPassword456', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->first()->name)->toBe('current-device');
});

it('supports the Flutter profile change-password alias', function () {
    $user = User::factory()->create([
        'password' => 'CurrentPassword123',
    ]);
    $token = $user->createToken('flutter-client');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/profile/change-password', [
            'current_password' => 'CurrentPassword123',
            'new_password' => 'UpdatedPassword456',
            'new_password_confirmation' => 'UpdatedPassword456',
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Hash::check('UpdatedPassword456', $user->refresh()->password))->toBeTrue();
});

it('rejects a change password request when the current password is incorrect', function () {
    $user = User::factory()->create([
        'password' => 'CurrentPassword123',
    ]);
    $token = $user->createToken('current-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/auth/password/change', [
            'current_password' => 'WrongPassword123',
            'new_password' => 'UpdatedPassword456',
            'new_password_confirmation' => 'UpdatedPassword456',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect(Hash::check('CurrentPassword123', $user->refresh()->password))->toBeTrue();
});

it('requires the password confirmation and strong password rules', function () {
    $user = User::factory()->create([
        'password' => 'CurrentPassword123',
    ]);
    $token = $user->createToken('current-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/auth/password/change', [
            'current_password' => 'CurrentPassword123',
            'new_password' => 'weak',
            'new_password_confirmation' => 'different',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['new_password']);
});
