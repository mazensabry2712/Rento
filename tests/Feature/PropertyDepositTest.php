<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function propertyDepositTestPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Apartment with flexible deposit',
        'monthly_price' => 3500,
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'notes' => 'Near the university.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ], $overrides);
}

it('calculates a percentage deposit per person and its flexible installment amounts', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'percentage',
                'value' => 50,
                'basis' => 'per_person',
                'installments' => [
                    ['label' => 'عند الاتفاق', 'percentage' => 30],
                    ['label' => 'عند الاستلام', 'percentage' => 70],
                ],
                'refundable' => true,
                'terms' => 'يرد بعد معاينة الشقة وتسوية المستحقات.',
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.enabled', true)
        ->assertJsonPath('data.property.deposit.calculation_type', 'percentage')
        ->assertJsonPath('data.property.deposit.value', 50)
        ->assertJsonPath('data.property.deposit.value_unit', 'percentage')
        ->assertJsonPath('data.property.deposit.basis', 'per_person')
        ->assertJsonPath('data.property.deposit.amount', 1750)
        ->assertJsonPath('data.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.property.deposit.installments.0.percentage', 30)
        ->assertJsonPath('data.property.deposit.installments.0.amount', 525)
        ->assertJsonPath('data.property.deposit.installments.1.percentage', 70)
        ->assertJsonPath('data.property.deposit.installments.1.amount', 1225)
        ->assertJsonPath('data.property.deposit.refundable', true);

    $property = Property::query()->findOrFail($response->json('data.property.id'));

    expect($property->deposit_enabled)->toBeTrue()
        ->and((float) $property->deposit_value)->toBe(50.0)
        ->and($property->deposit_basis)->toBe('per_person')
        ->and(count($property->deposit_installments))->toBe(2);
});

it('supports a fixed property deposit and defaults to one full installment', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'fixed',
                'value' => 1250,
                'basis' => 'property',
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.enabled', true)
        ->assertJsonPath('data.property.deposit.amount', 1250)
        ->assertJsonPath('data.property.deposit.basis', 'property')
        ->assertJsonPath('data.property.deposit.installments.0.label', 'دفعة واحدة')
        ->assertJsonPath('data.property.deposit.installments.0.percentage', 100)
        ->assertJsonPath('data.property.deposit.installments.0.amount', 1250);
});

it('keeps legacy properties deposit-free and lets the owner disable an existing deposit', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload())
        ->assertCreated()
        ->assertJsonPath('data.property.deposit.enabled', false)
        ->assertJsonPath('data.property.deposit.amount', null)
        ->assertJsonPath('data.property.deposit.installments', []);

    $propertyId = $response->json('data.property.id');

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'fixed',
                'value' => 900,
                'basis' => 'per_person',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.property.deposit.enabled', true)
        ->assertJsonPath('data.property.deposit.amount', 900);

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'deposit' => ['enabled' => false],
        ])
        ->assertOk()
        ->assertJsonPath('data.property.deposit.enabled', false)
        ->assertJsonPath('data.property.deposit.calculation_type', null)
        ->assertJsonPath('data.property.deposit.value', null);

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'deposit_enabled' => false,
        'deposit_calculation_type' => null,
        'deposit_value' => null,
        'deposit_basis' => null,
    ]);
});

it('rejects installment splits that do not total exactly one hundred percent', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'fixed',
                'value' => 1000,
                'basis' => 'property',
                'installments' => [
                    ['label' => 'الدفعة الأولى', 'percentage' => 60],
                    ['label' => 'الدفعة الثانية', 'percentage' => 30],
                ],
            ],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit.installments');

    $this->assertDatabaseCount('properties', 0);
});

it('rejects a percentage deposit above the supported maximum', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'percentage',
                'value' => 1000.01,
                'basis' => 'property',
            ],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit.value');

    $this->assertDatabaseCount('properties', 0);
});

it('keeps every installment non-negative when small deposit amounts are rounded', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('deposit-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyDepositTestPayload([
            'deposit' => [
                'enabled' => true,
                'calculation_type' => 'fixed',
                'value' => 0.02,
                'basis' => 'property',
                'installments' => [
                    ['label' => 'First', 'percentage' => 25],
                    ['label' => 'Second', 'percentage' => 25],
                    ['label' => 'Third', 'percentage' => 25],
                    ['label' => 'Fourth', 'percentage' => 25],
                ],
            ],
        ]))
        ->assertCreated();

    $amounts = array_column($response->json('data.property.deposit.installments'), 'amount');

    expect(min($amounts))->toBeGreaterThanOrEqual(0)
        ->and(array_sum($amounts))->toBe(0.02);
});
