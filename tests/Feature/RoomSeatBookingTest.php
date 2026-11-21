<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyRoom;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function roomSeatBookingTestToken(User $user): string
{
    return $user->createToken('room-seat-booking-test')->plainTextToken;
}

function roomSeatBookingTestProperty(User $owner, string $housingType = 'boys'): Property
{
    return Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Room seat booking test property',
        'monthly_price' => 1000,
        'rooms_count' => 1,
        'bathrooms_count' => 1,
        'property_type' => 'student',
        'housing_type' => $housingType,
        'capacity' => 3,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
        'is_hidden' => false,
    ]);
}

function createRoomSeatBookingTestRoom($test, User $owner, Property $property, string $name = 'Room 1', array $overrides = []): array
{
    $response = $test->withToken(roomSeatBookingTestToken($owner))
        ->postJson('/api/v1/owner/properties/'.$property->id.'/rooms', array_merge([
            'name' => $name,
            'monthly_price' => 1000,
            'pricing_unit' => 'bed',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'has_ac' => true,
            'has_window' => true,
            'has_balcony' => true,
        ], $overrides))
        ->assertCreated()
        ->assertJsonPath('data.room.room_number', 1)
        ->assertJsonPath('data.room.beds_count', 3)
        ->assertJsonPath('data.room.whole_room.discount_percent', 10)
        ->assertJsonPath('data.room.whole_room.base_price', 3000)
        ->assertJsonPath('data.room.whole_room.discount_amount', 300)
        ->assertJsonPath('data.room.whole_room.final_price', 2700)
        ->assertJsonPath('data.room.has_ac', true)
        ->assertJsonPath('data.room.has_window', true)
        ->assertJsonPath('data.room.has_balcony', true);

    // The room creation mutation returns a previously submitted property to review.
    // These booking tests simulate the admin approval step before public booking is allowed.
    // Refresh first: the room API changed the database row, while this model instance is stale.
    $property->refresh()->forceFill([
        'status' => 'approved',
        'is_approved' => true,
        'is_hidden' => false,
        'reviewed_at' => now(),
    ])->save();

    expect($property->fresh()->only([
        'status',
        'is_approved',
        'availability_status',
        'is_hidden',
    ]))->toMatchArray([
        'status' => 'approved',
        'is_approved' => true,
        'availability_status' => 'available',
        'is_hidden' => false,
    ]);

    // The next request may authenticate as a different user; do not reuse
    // the owner's cached Sanctum guard from the room-management request.
    app('auth')->forgetGuards();

    return $response->json('data.room');
}

it('creates numbered individual beds and shows their availability and room discount', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);

    expect($room['beds'])->toHaveCount(3)
        ->and(array_column($room['beds'], 'bed_number'))->toBe([1, 2, 3])
        ->and(collect($room['beds'])->every(fn (array $bed): bool => $bed['is_available']))->toBeTrue();

    $this->assertDatabaseCount('property_room_beds', 3);

    $this->app['auth']->forgetGuards();
    $this->flushHeaders(); // Public property details must be requested as a guest.

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.rooms.0.beds.0.bed_number', 1)
        ->assertJsonPath('data.rooms.0.beds.0.status', 'available')
        ->assertJsonPath('data.rooms.0.whole_room.final_price', 2700);
});

it('reserves the exact selected bed and prevents a second requester from taking it', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);
    $selectedBed = $room['beds'][0];

    $firstStudent = User::factory()->student()->create(['gender' => 'male']);
    $secondStudent = User::factory()->student()->create(['gender' => 'male']);

    $booking = $this->withToken(roomSeatBookingTestToken($firstStudent))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$selectedBed['id']],
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.booking_mode', 'bed')
        ->assertJsonPath('data.booking.beds_count', 1)
        ->assertJsonPath('data.booking.beds.0.id', $selectedBed['id'])
        ->assertJsonPath('data.booking.beds.0.bed_number', 1)
        ->assertJsonPath('data.booking.rent.amount', 1000);

    $this->app['auth']->forgetGuards();

    $this->withToken(roomSeatBookingTestToken($secondStudent))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$selectedBed['id']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bed_ids');

    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.rooms.0.beds.0.status', 'reserved')
        ->assertJsonPath('data.rooms.0.beds.1.status', 'available');

    $this->assertDatabaseHas('booking_room_beds', [
        'booking_id' => $booking->json('data.booking.id'),
        'property_room_bed_id' => $selectedBed['id'],
    ]);
});

it('reserves every bed when a student books the whole room and applies the owner discount', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);

    $wholeRoomStudent = User::factory()->student()->create(['gender' => 'male']);
    $otherStudent = User::factory()->student()->create(['gender' => 'male']);

    $booking = $this->withToken(roomSeatBookingTestToken($wholeRoomStudent))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'whole_room',
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.booking_mode', 'whole_room')
        ->assertJsonPath('data.booking.beds_count', 3)
        ->assertJsonPath('data.booking.rent.base_amount', 3000)
        ->assertJsonPath('data.booking.rent.discount_percent', 10)
        ->assertJsonPath('data.booking.rent.discount_amount', 300)
        ->assertJsonPath('data.booking.rent.amount', 2700)
        ->assertJsonCount(3, 'data.booking.beds');

    $this->app['auth']->forgetGuards();

    $this->withToken(roomSeatBookingTestToken($otherStudent))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bed_ids');

    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.rooms.0.beds.0.status', 'reserved')
        ->assertJsonPath('data.rooms.0.beds.1.status', 'reserved')
        ->assertJsonPath('data.rooms.0.beds.2.status', 'reserved');

    $this->assertDatabaseCount('booking_room_beds', 3);
    $this->assertDatabaseHas('bookings', [
        'id' => $booking->json('data.booking.id'),
        'booking_mode' => 'whole_room',
        'beds_count' => 3,
    ]);
});

it('keeps student boys and girls housing separated when a student chooses a bed or a whole room', function (): void {
    $owner = User::factory()->owner()->create();
    $girlsProperty = roomSeatBookingTestProperty($owner, 'girls');
    $room = createRoomSeatBookingTestRoom($this, $owner, $girlsProperty);

    $maleStudent = User::factory()->student()->create(['gender' => 'male']);

    $this->withToken(roomSeatBookingTestToken($maleStudent))
        ->postJson('/api/v1/bookings', [
            'property_id' => $girlsProperty->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id')
        ->assertJsonPath('message', 'This student housing is not available for your gender.');

    $this->assertDatabaseCount('bookings', 0);
});

it('keeps legacy beds_count booking clients working by assigning available seat IDs automatically', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);
    $student = User::factory()->student()->create(['gender' => 'male']);

    $response = $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'beds_count' => 2,
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.booking_mode', 'bed')
        ->assertJsonPath('data.booking.beds_count', 2)
        ->assertJsonPath('data.booking.beds.0.bed_number', 1)
        ->assertJsonPath('data.booking.beds.1.bed_number', 2)
        ->assertJsonPath('data.booking.rent.amount', 2000)
        ->assertJsonPath('data.booking.deposit.amount', 2000);

    $this->assertDatabaseCount('booking_room_beds', 2);
    $this->assertDatabaseHas('bookings', [
        'id' => $response->json('data.booking.id'),
        'booking_mode' => 'bed',
        'beds_count' => 2,
    ]);
});

it('charges the configured per-bed deposit for every selected bed and preserves the booking snapshot', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'Room with per-bed deposit', [
        'deposit_per_bed_amount' => 275,
        'deposit_per_bed_terms' => 'تأمين كل سرير مستقل ويرد بعد التسوية.',
    ]);
    $student = User::factory()->student()->create(['gender' => 'male']);

    $response = $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id'], $room['beds'][1]['id']],
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.beds_count', 2)
        ->assertJsonPath('data.booking.deposit.amount', 550)
        ->assertJsonPath('data.booking.deposit.basis', 'per_bed')
        ->assertJsonPath('data.booking.deposit.per_bed_amount', 275)
        ->assertJsonPath('data.booking.deposit.beds_count', 2)
        ->assertJsonPath('data.booking.deposit.terms', 'تأمين كل سرير مستقل ويرد بعد التسوية.');

    $booking = Booking::query()->findOrFail($response->json('data.booking.id'));

    expect((float) $booking->deposit_snapshot['amount'])->toBe(550.0)
        ->and((float) $booking->deposit_snapshot['per_bed_amount'])->toBe(275.0);

    $this->app['auth']->forgetGuards();

    $this->withToken(roomSeatBookingTestToken($owner))
        ->patchJson('/api/v1/owner/properties/'.$property->id.'/rooms/'.$room['id'], [
            'deposit_per_bed_amount' => 400,
            'deposit_per_bed_terms' => 'شروط تأمين جديدة.',
        ])
        ->assertOk()
        ->assertJsonPath('data.room.deposit.per_bed_amount', 400);

    expect((float) Booking::query()->findOrFail($booking->id)->deposit_snapshot['amount'])->toBe(550.0);
});

it('rejects a property-level fixed deposit above one month of rent', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);

    $this->withToken(roomSeatBookingTestToken($owner))
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'deposit' => ['amount' => 1000.01],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit.amount');
});

it('rejects per-bed deposits above one month of rent after the whole-room discount', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);

    $this->withToken(roomSeatBookingTestToken($owner))
        ->postJson('/api/v1/owner/properties/'.$property->id.'/rooms', [
            'name' => 'Deposit at the monthly rent limit',
            'monthly_price' => 1000,
            'pricing_unit' => 'bed',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'deposit_per_bed_amount' => 900,
        ])
        ->assertCreated()
        ->assertJsonPath('data.room.deposit.per_bed_amount', 900);

    $this->app['auth']->forgetGuards();

    $otherOwner = User::factory()->owner()->create();
    $otherProperty = roomSeatBookingTestProperty($otherOwner);

    $this->withToken(roomSeatBookingTestToken($otherOwner))
        ->postJson('/api/v1/owner/properties/'.$otherProperty->id.'/rooms', [
            'name' => 'Deposit above the monthly rent limit',
            'monthly_price' => 1000,
            'pricing_unit' => 'bed',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'deposit_per_bed_amount' => 900.01,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit_per_bed_amount');
});

it('limits a whole-room-priced deposit to the per-bed share of one monthly rent', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);

    $this->withToken(roomSeatBookingTestToken($owner))
        ->postJson('/api/v1/owner/properties/'.$property->id.'/rooms', [
            'name' => 'Whole room rent deposit limit',
            'monthly_price' => 3000,
            'pricing_unit' => 'room',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'deposit_per_bed_amount' => 1000,
        ])
        ->assertCreated()
        ->assertJsonPath('data.room.deposit.per_bed_amount', 1000);

    $this->app['auth']->forgetGuards();

    $otherOwner = User::factory()->owner()->create();
    $otherProperty = roomSeatBookingTestProperty($otherOwner);

    $this->withToken(roomSeatBookingTestToken($otherOwner))
        ->postJson('/api/v1/owner/properties/'.$otherProperty->id.'/rooms', [
            'name' => 'Whole room rent deposit above limit',
            'monthly_price' => 3000,
            'pricing_unit' => 'room',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'deposit_per_bed_amount' => 1000.01,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit_per_bed_amount');
});

it('prevents lowering monthly rent below an already configured per-bed deposit', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'Room with existing deposit', [
        'deposit_per_bed_amount' => 900,
    ]);

    $this->withToken(roomSeatBookingTestToken($owner))
        ->patchJson('/api/v1/owner/properties/'.$property->id.'/rooms/'.$room['id'], [
            'monthly_price' => 800,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit_per_bed_amount');
});

it('does not create a booking from a legacy per-bed deposit above the rent limit', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'Legacy over-limit deposit', [
        'deposit_per_bed_amount' => 275,
    ]);

    PropertyRoom::query()->findOrFail($room['id'])
        ->forceFill(['deposit_per_bed_amount' => 1500])
        ->save();

    $student = User::factory()->student()->create(['gender' => 'male']);

    $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deposit_per_bed_amount');

    $this->assertDatabaseCount('bookings', 0);
});

it('caps a legacy property-level deposit offer at the selected monthly rent', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $property->forceFill([
        'deposit_amount' => 1500,
        'deposit_is_offer' => true,
        'deposit_terms' => 'Legacy property deposit terms.',
    ])->save();

    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'Room using property deposit');
    $student = User::factory()->student()->create(['gender' => 'male']);

    $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id']],
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.rent.amount', 1000)
        ->assertJsonPath('data.booking.deposit.amount', 1000);
});

it('multiplies the per-bed deposit by every physical bed in a whole-room booking', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'Whole room with per-bed deposit', [
        'deposit_per_bed_amount' => 125,
    ]);
    $student = User::factory()->student()->create(['gender' => 'male']);

    $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'whole_room',
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.booking_mode', 'whole_room')
        ->assertJsonPath('data.booking.beds_count', 3)
        ->assertJsonPath('data.booking.deposit.amount', 375)
        ->assertJsonPath('data.booking.deposit.per_bed_amount', 125)
        ->assertJsonPath('data.booking.deposit.beds_count', 3);
});

it('exposes the configured per-bed deposit in public property room details', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    createRoomSeatBookingTestRoom($this, $owner, $property, 'Public per-bed deposit room', [
        'deposit_per_bed_amount' => 180,
        'deposit_per_bed_terms' => 'تأمين السرير الواحد.',
    ]);

    $this->app['auth']->forgetGuards();
    $this->flushHeaders();

    $this->getJson('/api/v1/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.rooms.0.deposit.per_bed_amount', 180)
        ->assertJsonPath('data.rooms.0.deposit.currency', 'EGP')
        ->assertJsonPath('data.rooms.0.deposit.terms', 'تأمين السرير الواحد.')
        ->assertJsonPath('data.rooms.0.deposit.is_configured', true);
});

it('lets a room explicitly disable the property-level deposit with a zero per-bed amount', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner);
    $property->forceFill([
        'deposit_amount' => 1500,
        'deposit_is_offer' => true,
        'deposit_terms' => 'Property-level terms.',
    ])->save();

    $room = createRoomSeatBookingTestRoom($this, $owner, $property, 'No deposit room', [
        'deposit_per_bed_amount' => 0,
    ]);
    $student = User::factory()->student()->create(['gender' => 'male']);

    $this->withToken(roomSeatBookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'room_id' => $room['id'],
            'booking_mode' => 'bed',
            'bed_ids' => [$room['beds'][0]['id']],
        ])
        ->assertCreated()
        ->assertJsonPath('data.booking.deposit.amount', 0)
        ->assertJsonPath('data.booking.deposit.basis', 'per_bed')
        ->assertJsonPath('data.booking.deposit.per_bed_amount', 0);
});



it('allows matching students to read public student room and bed inventory without management access', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner, 'boys');
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);

    $student = User::factory()->student()->create(['gender' => 'male']);
    $studentToken = roomSeatBookingTestToken($student);

    $this->withToken($studentToken)
        ->getJson('/api/v1/owner/properties/'.$property->id.'/rooms')
        ->assertOk()
        ->assertJsonPath('data.rooms.0.id', $room['id'])
        ->assertJsonPath('data.rooms.0.beds.0.is_available', true);

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->postJson('/api/v1/owner/properties/'.$property->id.'/rooms', [
            'name' => 'Unauthorized room',
            'monthly_price' => 900,
            'pricing_unit' => 'bed',
            'beds_count' => 2,
        ])
        ->assertForbidden();
});

it('hides student rooms from regular tenants and students of the other housing gender', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner, 'boys');
    createRoomSeatBookingTestRoom($this, $owner, $property);

    $tenant = User::factory()->create(['role' => 'tenant']);
    $this->withToken(roomSeatBookingTestToken($tenant))
        ->getJson('/api/v1/owner/properties/'.$property->id.'/rooms')
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $femaleStudent = User::factory()->student()->create(['gender' => 'female']);
    $this->withToken(roomSeatBookingTestToken($femaleStudent))
        ->getJson('/api/v1/owner/properties/'.$property->id.'/rooms')
        ->assertNotFound();
});

it('allows brokers to read another owners approved student room inventory', function (): void {
    $owner = User::factory()->owner()->create();
    $property = roomSeatBookingTestProperty($owner, 'girls');
    $room = createRoomSeatBookingTestRoom($this, $owner, $property);

    $broker = User::factory()->create(['role' => 'broker']);
    $this->withToken(roomSeatBookingTestToken($broker))
        ->getJson('/api/v1/owner/properties/'.$property->id.'/rooms')
        ->assertOk()
        ->assertJsonPath('data.rooms.0.id', $room['id']);
});
