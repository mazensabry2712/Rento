<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function propertyDepositTestPayload(array $overrides = []): array
{
    $payload = array_merge([
        'title' => 'Apartment with fixed deposit',
        'monthly_price' => 3500,
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'air_conditioning' => 'normal',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'address_description' => 'Building 4 near the university.',
        'floor_number' => 1,
        'notes' => 'Near the university.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ], $overrides);

    if ($payload['property_type'] !== 'tenant') {
        unset($payload['air_conditioning']);
    }

    return $payload;
}

it('requires a fixed EGP deposit amount and returns optional terms', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'amount' => 1500,
                'terms' => 'يتم الاتفاق على شروط التأمين بين الطرفين.',
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.amount', 1500)
        ->assertJsonPath('data.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.property.deposit.terms', 'يتم الاتفاق على شروط التأمين بين الطرفين.');

    $deposit = $response->json('data.property.deposit');

    expect(array_keys($deposit))->toBe(['amount', 'currency', 'terms', 'is_offer'])
        ->and($deposit['is_offer'])->toBeTrue();

    $property = Property::query()->findOrFail($response->json('data.property.id'));

    expect((float) $property->deposit_amount)->toBe(1500.0)
        ->and($property->deposit_terms)->toBe('يتم الاتفاق على شروط التأمين بين الطرفين.');
});

it('defaults the deposit to one monthly rent when the owner submits terms without an amount', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'terms' => 'يتم الاتفاق على شروط التأمين بين الطرفين.',
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.amount', 3500)
        ->assertJsonPath('data.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.property.deposit.terms', 'يتم الاتفاق على شروط التأمين بين الطرفين.')
        ->assertJsonPath('data.property.deposit.is_offer', false);

    $property = Property::query()->findOrFail($response->json('data.property.id'));

    expect((float) $property->deposit_amount)->toBe(3500.0)
        ->and($property->deposit_is_offer)->toBeFalse();

    $this->assertDatabaseCount('properties', 1);
});

it('allows deposit terms to be omitted', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => ['amount' => 2500],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.amount', 2500)
        ->assertJsonPath('data.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.property.deposit.terms', null);
});

it('rejects a non-positive or excessive deposit amount', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => ['amount' => 0],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit.amount');

    $this->assertDatabaseCount('properties', 0);
});

it('rejects a positive student property deposit when monthly rent is null', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('student-deposit-without-rent-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'property_type' => 'student',
            'capacity' => 3,
            'housing_type' => 'boys',
            'monthly_price' => null,
            'deposit' => ['amount' => 500],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit.amount');

    $this->assertDatabaseCount('properties', 0);
});

it('allows partial deposit updates without overwriting the omitted field', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'amount' => 1000,
                'terms' => 'Initial terms.',
            ],
        ]))
        ->assertCreated();

    $propertyId = $response->json('data.property.id');

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'deposit' => ['terms' => 'Updated terms only.'],
        ])
        ->assertOk()
        ->assertJsonPath('data.property.deposit.amount', 1000)
        ->assertJsonPath('data.property.deposit.terms', 'Updated terms only.');

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'deposit' => ['amount' => 1250],
        ])
        ->assertOk()
        ->assertJsonPath('data.property.deposit.amount', 1250)
        ->assertJsonPath('data.property.deposit.terms', 'Updated terms only.');

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'deposit_amount' => 1250,
        'deposit_terms' => 'Updated terms only.',
    ]);
});
