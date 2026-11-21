<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

it('assigns a different automatic code to every owner listing category', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device')->plainTextToken;

    $sharedPayload = [
        'title' => 'Apartment near university',
        'monthly_price' => 3500,
        'deposit' => ['amount' => 1500],
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'address_description' => 'Building 12 near the university.',
        'floor_number' => 2,
        'notes' => 'Close to public transport.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ];

    $tenantResponse = $this->withToken($token)->postJson(
        '/api/v1/owner/properties',
        array_merge($sharedPayload, [
            'property_type' => 'tenant',
            'air_conditioning' => 'normal',
            'code' => 'OWNER-CUSTOM-CODE',
        ]),
    );

    $tenantResponse
        ->assertCreated()
        ->assertJsonPath('data.property.property_type', 'tenant');

    $tenantCode = $tenantResponse->json('data.property.code');

    $studentResponse = $this->withToken($token)->postJson(
        '/api/v1/owner/properties',
        array_merge($sharedPayload, [
            'property_type' => 'student',
            'capacity' => 4,
            'housing_type' => 'boys',
            'code' => 'OWNER-CUSTOM-CODE',
        ]),
    );

    $studentResponse
        ->assertCreated()
        ->assertJsonPath('data.property.property_type', 'student')
        ->assertJsonPath('data.property.capacity', 4);

    $studentCode = $studentResponse->json('data.property.code');

    expect($tenantCode)
        ->toMatch('/^RNT-\d{8,}$/')
        ->and($studentCode)
        ->toMatch('/^RNT-\d{8,}$/')
        ->not->toBe($tenantCode)
        ->and($tenantCode)->not->toBe('OWNER-CUSTOM-CODE')
        ->and($studentCode)->not->toBe('OWNER-CUSTOM-CODE');

    // Two listing records mean two codes, regardless of capacity.
    $this->assertDatabaseCount('properties', 2);
    $this->assertDatabaseCount('property_code_registry', 2);
});

it('requires every property record to have a non-null code at database level', function () {
    $codeColumn = collect(Schema::getColumns('properties'))
        ->firstWhere('name', 'code');

    expect($codeColumn)->not->toBeNull()
        ->and($codeColumn['nullable'])->toBeFalse();
});
