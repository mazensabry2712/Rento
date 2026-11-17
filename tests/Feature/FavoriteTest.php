<?php

use App\Models\Favorite;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function favoritableProperty(array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => User::factory()->owner()->create()->id,
        'title' => 'Apartment near campus',
        'monthly_price' => 3000,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'student',
        'district' => 'Asyut',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'capacity' => 2,
        'housing_type' => 'boys',
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
    ], $overrides));
}

function favoriteToken(?User $user = null): string
{
    return ($user ?? User::factory()->student()->create())->createToken('test')->plainTextToken;
}

it('requires authentication', function () {
    $this->getJson('/api/v1/favorites')->assertUnauthorized();
    $this->postJson('/api/v1/favorites', ['property_id' => 1])->assertUnauthorized();
    $this->deleteJson('/api/v1/favorites/1')->assertUnauthorized();
});

it('allows owners to add, list and remove favorites', function () {
    $owner = User::factory()->owner()->create();
    $property = favoritableProperty();
    $token = favoriteToken($owner);

    $this->withToken($token)
        ->postJson('/api/v1/favorites', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.is_favorited', true);

    $this->withToken($token)
        ->getJson('/api/v1/favorites')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $property->id);

    $this->withToken($token)
        ->deleteJson("/api/v1/favorites/{$property->id}")
        ->assertOk()
        ->assertJsonPath('data.is_favorited', false);

    $this->assertDatabaseMissing('favorites', [
        'user_id' => $owner->id,
        'property_id' => $property->id,
    ]);
});

it('allows brokers to add, list and remove favorites like owners', function (): void {
    $broker = User::factory()->broker()->create();
    $property = favoritableProperty();
    $token = favoriteToken($broker);

    $this->withToken($token)
        ->postJson('/api/v1/favorites', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.is_favorited', true);

    $this->withToken($token)
        ->getJson('/api/v1/favorites')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $property->id);

    $this->withToken($token)
        ->deleteJson('/api/v1/favorites/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.is_favorited', false);

    $this->assertDatabaseMissing('favorites', [
        'user_id' => $broker->id,
        'property_id' => $property->id,
    ]);
});

it('does not allow pending accounts to use favorites', function () {
    $user = User::factory()->student()->create(['status' => 'pending']);

    $this->withToken(favoriteToken($user))
        ->getJson('/api/v1/favorites')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_pending');
});

it('lets a student favorite an approved property', function () {
    $student = User::factory()->student()->create(['gender' => 'male']);
    $property = favoritableProperty();

    $this->withToken(favoriteToken($student))
        ->postJson('/api/v1/favorites', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.property_id', $property->id)
        ->assertJsonPath('data.is_favorited', true);

    $this->assertDatabaseHas('favorites', [
        'user_id' => $student->id,
        'property_id' => $property->id,
    ]);
});

it('lets a tenant favorite an approved regular apartment', function () {
    $tenant = User::factory()->create();
    $apartment = favoritableProperty([
        'property_type' => 'tenant',
        'capacity' => null,
        'housing_type' => null,
    ]);

    $this->withToken(favoriteToken($tenant))
        ->postJson('/api/v1/favorites', ['property_id' => $apartment->id])
        ->assertCreated();
});

it('prevents tenants from favoriting student housing and hides legacy student favorites', function () {
    $tenant = User::factory()->create();
    $studentHousing = favoritableProperty();
    $apartment = favoritableProperty([
        'property_type' => 'tenant',
        'capacity' => null,
        'housing_type' => null,
    ]);
    Favorite::query()->create(['user_id' => $tenant->id, 'property_id' => $studentHousing->id]);
    Favorite::query()->create(['user_id' => $tenant->id, 'property_id' => $apartment->id]);
    $token = favoriteToken($tenant);

    $this->withToken($token)
        ->postJson('/api/v1/favorites', ['property_id' => $studentHousing->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/favorites')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $apartment->id);
});

it('is idempotent when favoriting the same property twice', function () {
    $student = User::factory()->student()->create(['gender' => 'male']);
    $property = favoritableProperty();
    $token = favoriteToken($student);

    $this->withToken($token)->postJson('/api/v1/favorites', ['property_id' => $property->id])->assertCreated();
    $this->withToken($token)
        ->postJson('/api/v1/favorites', ['property_id' => $property->id])
        ->assertOk()
        ->assertJsonPath('data.is_favorited', true);

    expect(Favorite::query()->where('user_id', $student->id)->count())->toBe(1);
});

it('rejects properties that are missing, unapproved or archived', function () {
    $token = favoriteToken();

    $pending = favoritableProperty(['status' => 'pending', 'is_approved' => false]);
    $archived = favoritableProperty();
    $archived->delete();

    foreach ([999999, $pending->id, $archived->id] as $propertyId) {
        $this->withToken($token)
            ->postJson('/api/v1/favorites', ['property_id' => $propertyId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('property_id');
    }

    expect(Favorite::query()->count())->toBe(0);
});

it('requires a property id', function () {
    $this->withToken(favoriteToken())
        ->postJson('/api/v1/favorites', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');
});

it('lists favorites newest first and only for the current user', function () {
    $student = User::factory()->student()->create(['gender' => 'male']);
    $other = User::factory()->student()->create();
    $first = favoritableProperty(['title' => 'First saved apartment']);
    $second = favoritableProperty(['title' => 'Second saved apartment']);
    $othersOnly = favoritableProperty(['title' => 'Someone else apartment']);

    Favorite::query()->create(['user_id' => $student->id, 'property_id' => $first->id]);
    Favorite::query()->create(['user_id' => $student->id, 'property_id' => $second->id]);
    Favorite::query()->create(['user_id' => $other->id, 'property_id' => $othersOnly->id]);

    $response = $this->withToken(favoriteToken($student))
        ->getJson('/api/v1/favorites')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.1.id', $first->id)
        ->assertJsonPath('data.0.owner.full_name', $second->owner->full_name)
        ->assertJsonPath('data.0.owner.phone', $second->owner->phone)
        ->assertJsonMissingPath('data.0.owner.id')
        ->assertJsonMissingPath('data.0.owner.email');

    expect($response->json('data.0.owner'))->toBe([
        'full_name' => $second->owner->full_name,
        'phone' => $second->owner->phone,
    ]);
});

it('hides favorites whose property is no longer visible without erroring', function () {
    $student = User::factory()->student()->create(['gender' => 'male']);
    $visible = favoritableProperty();
    $archived = favoritableProperty();
    $cancelled = favoritableProperty();
    $legacyInconsistent = favoritableProperty();

    foreach ([$visible, $archived, $cancelled, $legacyInconsistent] as $property) {
        Favorite::query()->create(['user_id' => $student->id, 'property_id' => $property->id]);
    }

    $archived->delete();
    $cancelled->forceFill(['status' => 'cancelled', 'is_approved' => false])->save();
    $legacyInconsistent->forceFill(['status' => 'cancelled', 'is_approved' => true])->save();

    $this->withToken(favoriteToken($student))
        ->getJson('/api/v1/favorites')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visible->id);
});

it('removes a favorite and stays idempotent', function () {
    $student = User::factory()->student()->create();
    $property = favoritableProperty();
    Favorite::query()->create(['user_id' => $student->id, 'property_id' => $property->id]);
    $token = favoriteToken($student);

    foreach ([1, 2] as $attempt) {
        $this->withToken($token)
            ->deleteJson("/api/v1/favorites/{$property->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorited', false);
    }

    $this->assertDatabaseMissing('favorites', ['user_id' => $student->id, 'property_id' => $property->id]);
});

it('lets a user remove a favorite for an archived property', function () {
    $student = User::factory()->student()->create();
    $property = favoritableProperty();
    Favorite::query()->create(['user_id' => $student->id, 'property_id' => $property->id]);
    $property->delete();

    $this->withToken(favoriteToken($student))
        ->deleteJson("/api/v1/favorites/{$property->id}")
        ->assertOk();

    $this->assertDatabaseCount('favorites', 0);
});

it('never removes another user\'s favorite', function () {
    $student = User::factory()->student()->create();
    $other = User::factory()->student()->create();
    $property = favoritableProperty();
    Favorite::query()->create(['user_id' => $other->id, 'property_id' => $property->id]);

    $this->withToken(favoriteToken($student))
        ->deleteJson("/api/v1/favorites/{$property->id}")
        ->assertOk();

    $this->assertDatabaseHas('favorites', ['user_id' => $other->id, 'property_id' => $property->id]);
});
