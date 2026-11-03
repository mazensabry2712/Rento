<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('returns the authenticated user profile without sensitive fields', function () {
    $user = User::factory()->create();
    $token = $user->createToken('profile-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.full_name', $user->full_name)
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.national_id');
});

it('updates editable profile fields without changing protected account fields', function () {
    $user = User::factory()->create([
        'full_name' => 'Original Name',
        'email' => 'original@example.com',
        'role' => 'tenant',
        'governorate' => 'Asyut',
    ]);
    $token = $user->createToken('profile-device');

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/profile', [
            'full_name' => 'Updated Name',
            'gender' => 'female',
            'phone' => '+201111222333',
            'governorate' => 'Cairo',
            'email' => 'attacker@example.com',
            'role' => 'admin',
            'national_id' => '29501019999999',
        ])
        ->assertOk()
        ->assertJsonPath('data.user.full_name', 'Updated Name')
        ->assertJsonPath('data.user.gender', 'female')
        ->assertJsonPath('data.user.governorate', 'Cairo')
        ->assertJsonPath('data.user.role', 'tenant')
        ->assertJsonMissingPath('data.user.national_id');

    $user->refresh();

    expect($user->email)->toBe('original@example.com')
        ->and($user->role->value)->toBe('tenant')
        ->and($user->national_id)->not->toBe('29501019999999');
});

it('does not allow an owner to add a governorate to the profile', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/profile', [
            'governorate' => 'Asyut',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate');

    expect($owner->fresh()->governorate)->toBeNull();
});

it('returns 401 when the profile is requested without authentication', function () {
    $this->getJson('/api/v1/profile')->assertUnauthorized();
});
