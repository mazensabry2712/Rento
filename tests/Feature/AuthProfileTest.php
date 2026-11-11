<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('returns the authenticated user profile with national id only in the private profile response', function () {
    $user = User::factory()->create();
    $token = $user->createToken('profile-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.full_name', $user->full_name)
        ->assertJsonPath('data.user.national_id', $user->national_id)
        ->assertJsonPath('data.user.avatar_url', null)
        ->assertJsonMissingPath('data.user.password');
});

it('updates full name, phone and governorate while ignoring protected profile fields', function () {
    $user = User::factory()->create([
        'full_name' => 'Original Name',
        'email' => 'original@example.com',
        'role' => 'tenant',
        'gender' => 'male',
        'governorate' => 'Asyut',
    ]);
    $token = $user->createToken('profile-device');

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/profile', [
            'full_name' => 'Updated Name',
            'phone' => '+201111222333',
            'email' => 'attacker@example.com',
            'role' => 'admin',
            'national_id' => '29501019999999',
            'gender' => 'female',
            'governorate' => 'Cairo',
        ])
        ->assertOk()
        ->assertJsonPath('data.user.full_name', 'Updated Name')
        ->assertJsonPath('data.user.phone', '+201111222333')
        ->assertJsonPath('data.user.role', 'tenant')
        ->assertJsonPath('data.user.governorate', 'القاهرة')
        ->assertJsonPath('data.user.governorate_value', 'Cairo')
        ->assertJsonPath('data.user.national_id', $user->national_id);

    $user->refresh();

    expect($user->email)->toBe('original@example.com')
        ->and($user->role->value)->toBe('tenant')
        ->and($user->gender)->toBe('male')
        ->and($user->governorate)->toBe('Cairo')
        ->and($user->national_id)->not->toBe('29501019999999');
});

it('uploads a profile avatar privately from the user profile endpoint', function () {
    Storage::fake('public');
    Storage::fake('all_photos');

    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.jpg';
    Storage::disk('public')->put($oldPath, 'old-avatar');
    $user->forceFill(['avatar_path' => $oldPath])->save();

    $token = $user->createToken('profile-device');

    $this->withToken($token->plainTextToken)
        ->post('/api/v1/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('new-avatar.png', 300, 300),
        ], [
            'Accept' => 'application/json',
        ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.full_name', $user->full_name)
        ->assertJsonPath('data.user.avatar_url', route('api.v1.users.avatar', $user->id));

    $user->refresh();

    expect($user->avatar_path)->not->toBe($oldPath);

    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('all_photos')->assertExists($user->avatar_path);

    $this->get(route('api.v1.users.avatar', $user->id))->assertOk();
});

it('returns 401 when the profile is requested without authentication', function () {
    $this->getJson('/api/v1/profile')->assertUnauthorized();
});
