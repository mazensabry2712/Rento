<?php

use App\Models\Amenity;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function propertyPayload(array $overrides = []): array
{
    $payload = array_merge([
        'title' => 'Student apartment near campus',
        'monthly_price' => 3500,
        'deposit' => ['amount' => 1500],
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'air_conditioning' => 'normal',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'address_description' => 'Detailed address near the university main gate.',
        'floor_number' => 0,
        'notes' => 'Close to public transport.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ], $overrides);

    if ($payload['property_type'] === 'student') {
        unset($payload['air_conditioning']);
    }

    return $payload;
}

it('allows student housing to be created without a property-level rent or deposit', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('student-property-nullable-test')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'property_type' => 'student',
            'capacity' => 4,
            'housing_type' => 'boys',
            'monthly_price' => null,
            'deposit' => ['amount' => null],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.property_type', 'student')
        ->assertJsonPath('data.property.monthly_price', null)
        ->assertJsonPath('data.property.deposit.amount', null);

    $this->assertDatabaseHas('properties', [
        'id' => $response->json('data.property.id'),
        'monthly_price' => null,
        'deposit_amount' => null,
        'deposit_is_offer' => true,
    ]);
});

it('still requires a rent amount for regular tenant listings', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('tenant-property-required-price-test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'monthly_price' => null,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('monthly_price');

    $this->assertDatabaseCount('properties', 0);
});

it('requires a cooling choice when creating a regular tenant apartment', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('property-air-conditioning-required-test')->plainTextToken;
    $payload = propertyPayload();
    unset($payload['air_conditioning']);

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('air_conditioning');

    $this->assertDatabaseCount('properties', 0);
});

it('allows an owner to create an air-conditioned regular apartment and update its cooling choice', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('property-air-conditioning-test')->plainTextToken;

    $created = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'air_conditioning' => 'air_conditioned',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.air_conditioning', 'air_conditioned');

    $propertyId = $created->json('data.property.id');

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'air_conditioning' => 'normal',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.air_conditioning', 'normal');

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'air_conditioning' => 'normal',
    ]);
});

it('allows an owner to create a property draft with its amenities', function () {
    $owner = User::factory()->owner()->create();
    $amenity = Amenity::query()->create([
        'name_ar' => 'إنترنت',
        'name_en' => 'Internet',
        'is_active' => true,
    ]);
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'amenities' => [$amenity->id],
            'code' => 'OWNER-DEFINED-CODE',
        ]))
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.property.property_type', 'tenant')
        ->assertJsonPath('data.property.status', 'pending')
        ->assertJsonPath('data.property.approval_status', 'pending')
        ->assertJsonPath('data.property.is_approved', false)
        ->assertJsonPath('data.property.governorate', 'أسيوط')
        ->assertJsonPath('data.property.governorate_value', 'Asyut')
        ->assertJsonPath('data.property.city', 'مركز أسيوط')
        ->assertJsonPath('data.property.city_value', 'Assuit')
        ->assertJsonPath('data.property.address_description', 'Detailed address near the university main gate.')
        ->assertJsonStructure(['data' => ['property' => ['code']]]);

    $property = Property::query()->firstOrFail();

    expect($property->user_id)->toBe($owner->id)
        ->and($property->code)->toMatch('/^RNT-\d{8,}$/')
        ->and($property->amenities()->whereKey($amenity->id)->exists())->toBeTrue();

    $this->assertDatabaseHas('properties', [
        'id' => $property->id,
        'monthly_price' => 3500,
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'is_approved' => false,
    ]);
});

it('gives brokers the same property creation, editing, photo upload and availability permissions as owners', function (): void {
    Storage::fake('all_photos');

    $broker = User::factory()->broker()->create();
    $token = $broker->createToken('broker-device')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload())
        ->assertCreated()
        ->assertJsonPath('data.property.status', 'pending');

    $propertyId = $response->json('data.property.id');

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'notes' => 'Updated by the broker.',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.notes', 'Updated by the broker.');

    $this->withToken($token)
        ->post('/api/v1/owner/properties/'.$propertyId.'/photos', [
            'category' => 'main',
            'photos' => array_map(
                fn (int $index) => UploadedFile::fake()->image("broker-photo-{$index}.jpg"),
                range(1, 6),
            ),
        ], ['Accept' => 'application/json'])
        ->assertCreated();

    $property = Property::query()->findOrFail($propertyId);
    $photo = $property->photos()->firstOrFail();

    $this->withToken($token)
        ->get('/api/v1/owner/properties/'.$propertyId.'/photos/'.$photo->id)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    $property->forceFill([
        'status' => 'approved',
        'is_approved' => true,
    ])->save();

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId.'/availability', [
            'availability_status' => 'rented',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.availability_status', 'rented');

    expect($property->fresh()->user_id)->toBe($broker->id)
        ->and($property->fresh()->photos()->count())->toBe(6);
});

it('assigns one permanent code per listing and never creates child codes from capacity', function () {
    $owner = User::factory()->owner()->create();

    $apartment = $owner->properties()->create(propertyPayload());
    $studentListing = $owner->properties()->create(propertyPayload([
        'property_type' => 'student',
        'capacity' => 4,
        'housing_type' => 'boys',
    ]));

    $apartmentCode = $apartment->code;
    $studentListingCode = $studentListing->code;

    expect($apartmentCode)->toMatch('/^RNT-\d{8,}$/')
        ->and($studentListingCode)->toMatch('/^RNT-\d{8,}$/')
        ->and($studentListingCode)->not->toBe($apartmentCode);

    // A student listing with capacity 4 still owns a single listing code.
    $this->assertDatabaseCount('property_code_registry', 2);

    $apartment->update(['title' => 'Updated apartment title']);
    expect($apartment->fresh()->code)->toBe($apartmentCode);

    $apartment->delete();
    $apartment->forceDelete();

    $newListing = $owner->properties()->create(propertyPayload());

    expect($newListing->code)->not->toBe($apartmentCode);

    $this->assertDatabaseHas('property_code_registry', [
        'code' => $apartmentCode,
        'property_id' => null,
    ]);
});

it('requires latitude and longitude when creating a property', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device')->plainTextToken;
    $payload = propertyPayload();
    unset($payload['latitude'], $payload['longitude']);

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude', 'longitude']);

    $this->assertDatabaseCount('properties', 0);
});

it('requires capacity and housing type for student properties', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'property_type' => 'student',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['capacity', 'housing_type']);

    $this->assertDatabaseCount('properties', 0);
});

it('rejects a city that does not belong to the selected governorate', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'governorate' => 'Alexandria',
            'city' => 'Assuit',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('city');

    $this->assertDatabaseCount('properties', 0);
});

it('requires a detailed address on creation and allows it to be cleared later', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $response = $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'address_description' => 'Near the university main gate, beside the pharmacy.',
        ]))
        ->assertCreated()
        ->assertJsonPath(
            'data.property.address_description',
            'Near the university main gate, beside the pharmacy.',
        );

    $propertyId = $response->json('data.property.id');

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'address_description' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.property.address_description', null);
});

it('stores student-only property fields when a student property is created', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'property_type' => 'student',
            'capacity' => 4,
            'housing_type' => 'girls',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.capacity', 4)
        ->assertJsonPath('data.property.housing_type', 'girls');
});

it('does not allow tenants to create properties', function () {
    $tenant = User::factory()->create();
    $token = $tenant->createToken('tenant-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/owner/properties', propertyPayload())
        ->assertForbidden();

    $this->assertDatabaseCount('properties', 0);
});

it('prevents an owner from viewing or updating another owners property', function () {
    $owner = User::factory()->owner()->create();
    $anotherOwner = User::factory()->owner()->create();
    $property = $anotherOwner->properties()->create(propertyPayload());
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/owner/properties/'.$property->id)
        ->assertNotFound();

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'title' => 'Unauthorized title update',
        ])
        ->assertNotFound();

    expect($property->fresh()->title)->toBe('Student apartment near campus');
});

it('submits a draft for review and allows only an admin to approve it', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $ownerToken = $owner->createToken('owner-device');
    $adminToken = $admin->createToken('admin-device');
    $property = $owner->properties()->create(propertyPayload());

    $this->withToken($ownerToken->plainTextToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/submit')
        ->assertOk()
        ->assertJsonPath('data.property.approval_status', 'pending');

    $this->withToken($ownerToken->plainTextToken)
        ->postJson('/api/v1/admin/properties/'.$property->id.'/approve')
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/properties/'.$property->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.property.is_approved', true)
        ->assertJsonPath('data.property.approval_status', 'approved')
        ->assertJsonPath('data.property.availability_status', 'available');

    expect($property->fresh()->is_approved)->toBeTrue()
        ->and($property->fresh()->reviewed_by_admin_id)->toBe($admin->id);
});

it('allows an admin to cancel a pending property with a reason', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $ownerToken = $owner->createToken('owner-device');
    $adminToken = $admin->createToken('admin-device');
    $property = $owner->properties()->create(propertyPayload());

    $this->withToken($ownerToken->plainTextToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/submit')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/properties/'.$property->id.'/cancel', [
            'reason' => 'Please provide clearer property photos.',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.status', 'cancelled')
        ->assertJsonPath('data.property.approval_status', 'cancelled')
        ->assertJsonPath('data.property.cancellation_reason', 'Please provide clearer property photos.');

    expect($property->fresh()->is_approved)->toBeFalse()
        ->and($property->fresh()->reviewed_at)->not->toBeNull();
});

it('allows owners to upload multiple categorized photos and update availability only after approval', function () {
    Storage::fake('all_photos');

    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $ownerToken = $owner->createToken('owner-device');
    $adminToken = $admin->createToken('admin-device');
    $property = $owner->properties()->create(propertyPayload());

    $this->withToken($ownerToken->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id.'/availability', [
            'availability_status' => 'rented',
        ])
        ->assertConflict();

    $this->withToken($ownerToken->plainTextToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/submit')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/properties/'.$property->id.'/approve')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id.'/availability', [
            'availability_status' => 'rented',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.availability_status', 'rented');

    $this->withToken($ownerToken->plainTextToken)
        ->post('/api/v1/owner/properties/'.$property->id.'/photos', [
            'category' => 'bedroom',
            'photos' => [
                UploadedFile::fake()->image('bedroom-one.jpg'),
                UploadedFile::fake()->image('bedroom-two.jpg'),
                UploadedFile::fake()->image('bedroom-three.jpg'),
                UploadedFile::fake()->image('bedroom-four.jpg'),
                UploadedFile::fake()->image('bedroom-five.jpg'),
                UploadedFile::fake()->image('bedroom-six.jpg'),
            ],
        ], [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$ownerToken->plainTextToken,
        ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    $this->assertDatabaseCount('property_photos', 6);

    expect($property->fresh()->approval_status)->toBe('pending');

    Storage::disk('all_photos')->assertExists($property->fresh()->photos()->firstOrFail()->storage_path);
});

it('allows small photo batches and rejects uploads above thirty photos total', function () {
    Storage::fake('all_photos');

    $owner = User::factory()->owner()->create();
    $property = $owner->properties()->create(propertyPayload());
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->post('/api/v1/owner/properties/'.$property->id.'/photos', [
            'category' => 'main',
            'photos' => array_map(
                fn (int $index) => UploadedFile::fake()->image("too-few-{$index}.jpg"),
                range(1, 5),
            ),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('success', true);

    $this->withToken($token->plainTextToken)
        ->post('/api/v1/owner/properties/'.$property->id.'/photos', [
            'category' => 'main',
            'photos' => array_map(
                fn (int $index) => UploadedFile::fake()->image("too-many-{$index}.jpg"),
                range(1, 31),
            ),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    $this->assertDatabaseCount('property_photos', 5);
});

it('rejects an upload that would take a property above thirty photos in total', function () {
    Storage::fake('all_photos');

    $owner = User::factory()->owner()->create();
    $property = $owner->properties()->create(propertyPayload());

    foreach (range(1, 25) as $index) {
        $property->photos()->create([
            'category' => 'main',
            'disk' => 'all_photos',
            'storage_path' => 'properties/'.$property->id.'/existing-'.$index.'.jpg',
            'sort_order' => $index - 1,
            'is_cover' => $index === 1,
        ]);
    }

    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->post('/api/v1/owner/properties/'.$property->id.'/photos', [
            'category' => 'main',
            'photos' => array_map(
                fn (int $index) => UploadedFile::fake()->image("overflow-{$index}.jpg"),
                range(1, 6),
            ),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    $this->assertDatabaseCount('property_photos', 25);
});

it('keeps draft property photos private until the property is approved', function () {
    Storage::fake('all_photos');

    $owner = User::factory()->owner()->create();
    $property = $owner->properties()->create(propertyPayload([
        'submitted_at' => now(),
    ]));
    $path = 'properties/'.$property->id.'/private-photo.jpg';
    Storage::disk('all_photos')->put($path, 'private image bytes');
    $photo = $property->photos()->create([
        'category' => 'main',
        'disk' => 'all_photos',
        'storage_path' => $path,
        'sort_order' => 0,
        'is_cover' => true,
    ]);

    $ownerToken = $owner->createToken('owner-device');

    $this->getJson('/api/v1/properties/'.$property->slug.'/photos/'.$photo->id)
        ->assertNotFound();

    $this->withToken($ownerToken->plainTextToken)
        ->get('/api/v1/owner/properties/'.$property->id.'/photos/'.$photo->id)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    $property->forceFill([
        'status' => 'approved',
        'is_approved' => true,
        'reviewed_at' => now(),
    ])->save();

    $student = User::factory()->student()->create();
    $studentToken = $student->createToken('student-device');

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken->plainTextToken)
        ->get('/api/v1/properties/'.$property->slug.'/photos/'.$photo->id)
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=3600, public');
});

it('allows partial edits for an existing student property and clears student-only fields when converted to tenant', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');
    $property = $owner->properties()->create(propertyPayload([
        'property_type' => 'student',
        'capacity' => 4,
        'housing_type' => 'girls',
    ]));

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'notes' => 'Updated student notes.',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.notes', 'Updated student notes.');

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'property_type' => 'tenant',
            'air_conditioning' => 'normal',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.property_type', 'tenant')
        ->assertJsonPath('data.property.capacity', null)
        ->assertJsonPath('data.property.housing_type', null);

    expect($property->fresh()->capacity)->toBeNull()
        ->and($property->fresh()->housing_type)->toBeNull();
});

it('allows an owner to clear rent and deposit on an existing student listing', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('student-property-update-nullable-test')->plainTextToken;
    $property = $owner->properties()->create(propertyPayload([
        'property_type' => 'student',
        'capacity' => 4,
        'housing_type' => 'girls',
    ]));

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'monthly_price' => null,
            'deposit' => ['amount' => null],
        ])
        ->assertOk()
        ->assertJsonPath('data.property.monthly_price', null)
        ->assertJsonPath('data.property.deposit.amount', null);

    $this->assertDatabaseHas('properties', [
        'id' => $property->id,
        'monthly_price' => null,
        'deposit_amount' => null,
        'deposit_is_offer' => true,
    ]);
});

it('requires student capacity and housing type when changing a tenant property to student', function () {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');
    $property = $owner->properties()->create(propertyPayload());

    $this->withToken($token->plainTextToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'property_type' => 'student',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['capacity', 'housing_type']);

    expect($property->fresh()->property_type)->toBe('tenant');
});

it('stores and returns the elevator and floor selected by the owner', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device')->plainTextToken;

    $response = $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'has_elevator' => true,
            'floor_number' => 2,
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.has_elevator', true)
        ->assertJsonPath('data.property.floor_number', 2)
        ->assertJsonPath('data.property.floor_label', 'تاني علوي');

    $propertyId = $response->json('data.property.id');

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'has_elevator' => true,
        'floor_number' => 2,
    ]);

    $this->withToken($token)
        ->patchJson('/api/v1/owner/properties/'.$propertyId, [
            'has_elevator' => false,
            'floor_number' => 0,
        ])
        ->assertOk()
        ->assertJsonPath('data.property.has_elevator', false)
        ->assertJsonPath('data.property.floor_number', 0)
        ->assertJsonPath('data.property.floor_label', 'أرضي');
});

it('accepts basement floors and rejects invalid floor values or elevator flags', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'has_elevator' => false,
            'floor_number' => -1,
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.floor_label', 'بدروم');

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', propertyPayload([
            'has_elevator' => 'sometimes',
            'floor_number' => 201,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['has_elevator', 'floor_number']);
});

it('requires a floor and detailed address for new property listings while elevator remains optional', function (): void {
    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device')->plainTextToken;
    $payload = propertyPayload();
    unset($payload['floor_number'], $payload['address_description']);

    $this->withToken($token)
        ->postJson('/api/v1/owner/properties', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['floor_number', 'address_description']);
});
