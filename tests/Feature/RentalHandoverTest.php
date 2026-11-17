<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalHandoverAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function rentalHandoverTestProperty(User $owner): Property
{
    return Property::query()->create([
        'user_id' => $owner->id,
        'title' => 'Rental handover property',
        'monthly_price' => 4200,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'rented',
        'capacity' => 1,
    ]);
}

function rentalHandoverTestRental(User $owner, User $tenant, string $status = 'confirmed', ?string $startsOn = null): Rental
{
    $property = rentalHandoverTestProperty($owner);
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'approved',
        'beds_count' => 1,
        'rent_snapshot' => [
            'amount' => 4200,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 4200,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => ['amount' => 4200, 'currency' => 'EGP'],
    ]);

    return Rental::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $owner->id,
        'status' => $status,
        'starts_on' => $startsOn ?? now()->toDateString(),
        'rent_snapshot' => $booking->rent_snapshot,
        'deposit_snapshot' => $booking->deposit_snapshot,
    ]);
}

function rentalHandoverTestToken(User $user): string
{
    return $user->createToken('rental-handover-test')->plainTextToken;
}

function rentalHandoverChecklist(string $type): array
{
    return [
        'checklist' => [
            'cleanliness' => 'clean',
            'electricity_meter_reading' => '1045',
            'water_meter_reading' => '320',
            'condition_notes' => 'No visible issues.',
            ...($type === 'check-in' ? [
                'keys_handed_over' => true,
                'furniture_present' => true,
                'appliances_working' => true,
            ] : [
                'keys_returned' => true,
                'furniture_complete' => true,
                'damages_reported' => false,
            ]),
        ],
        'notes' => 'Joint handover record.',
    ];
}

it('activates and completes a rental only after the other party confirms each handover', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $rental = rentalHandoverTestRental($owner, $tenant);
    $ownerToken = rentalHandoverTestToken($owner);
    $tenantToken = rentalHandoverTestToken($tenant);

    $checkIn = $this->withToken($ownerToken)
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-in', rentalHandoverChecklist('check-in'))
        ->assertCreated()
        ->assertJsonPath('data.handover.type', 'check-in')
        ->assertJsonPath('data.handover.status', 'pending_confirmation');

    $checkInId = $checkIn->json('data.handover.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$checkInId.'/confirm')
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken($tenantToken)
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$checkInId.'/confirm')
        ->assertOk()
        ->assertJsonPath('data.handover.status', 'confirmed');

    expect($rental->fresh()->status)->toBe('active')
        ->and($rental->fresh()->checked_in_at)->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $checkOut = $this->withToken($tenantToken)
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-out', rentalHandoverChecklist('check-out'))
        ->assertCreated()
        ->assertJsonPath('data.handover.type', 'check-out')
        ->assertJsonPath('data.handover.status', 'pending_confirmation');

    $checkOutId = $checkOut->json('data.handover.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$checkOutId.'/confirm')
        ->assertOk()
        ->assertJsonPath('data.handover.status', 'confirmed');

    expect($rental->fresh()->status)->toBe('completed')
        ->and($rental->fresh()->checked_out_at)->not->toBeNull()
        ->and($rental->booking()->firstOrFail()->fresh()->occupancy_released_at)->not->toBeNull()
        ->and($rental->booking()->firstOrFail()->fresh()->status)->toBe('approved')
        ->and($rental->property()->firstOrFail()->availability_status)->toBe('available');

    $nextTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $nextBooking = $rental->property->bookings()->create([
        'tenant_id' => $nextTenant->id,
        'status' => 'pending',
        'beds_count' => 1,
        'rent_snapshot' => ['amount' => 4200, 'currency' => 'EGP', 'pricing_unit' => 'property', 'unit_price' => 4200, 'beds_count' => 1],
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$nextBooking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('commission_entries', 0);
});

it('keeps rental status unchanged when a party disputes a handover until the submitter revises it and the other party confirms', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $rental = rentalHandoverTestRental($owner, $tenant);

    $response = $this->withToken(rentalHandoverTestToken($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-in', rentalHandoverChecklist('check-in'))
        ->assertCreated();

    $handoverId = $response->json('data.handover.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/dispute', [
            'reason' => 'The meter reading does not match the photo.',
        ])
        ->assertOk()
        ->assertJsonPath('data.handover.status', 'disputed');

    expect($rental->fresh()->status)->toBe('confirmed');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($tenant))
        ->patchJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId, rentalHandoverChecklist('check-in'))
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($owner))
        ->patchJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId, rentalHandoverChecklist('check-in'))
        ->assertOk()
        ->assertJsonPath('data.handover.status', 'pending_confirmation');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/confirm')
        ->assertOk();

    expect($rental->fresh()->status)->toBe('active');
});

it('rejects check-in before the agreed start date and check-out before confirmed check-in', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $futureRental = rentalHandoverTestRental($owner, $tenant, 'confirmed', now()->addDays(2)->toDateString());

    $this->withToken(rentalHandoverTestToken($owner))
        ->postJson('/api/v1/rentals/'.$futureRental->id.'/handovers/check-in', rentalHandoverChecklist('check-in'))
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $currentRental = rentalHandoverTestRental($owner, $tenant, 'confirmed');

    $this->withToken(rentalHandoverTestToken($tenant))
        ->postJson('/api/v1/rentals/'.$currentRental->id.'/handovers/check-out', rentalHandoverChecklist('check-out'))
        ->assertStatus(409);

    expect(RentalHandover::query()->count())->toBe(0);
});

it('stores handover photos privately and keeps downloads limited to rental parties', function (): void {
    Storage::fake('local');

    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $otherTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $rental = rentalHandoverTestRental($owner, $tenant);

    $response = $this->withToken(rentalHandoverTestToken($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-in', rentalHandoverChecklist('check-in'))
        ->assertCreated();

    $handoverId = $response->json('data.handover.id');

    $this->app['auth']->forgetGuards();

    $upload = $this->withToken(rentalHandoverTestToken($tenant))
        ->post('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/attachments', [
            'attachments' => [UploadedFile::fake()->image('meter.jpg')],
        ], ['Accept' => 'application/json'])
        ->assertCreated();

    $attachmentId = $upload->json('data.attachments.0.id');
    $attachment = RentalHandoverAttachment::query()->findOrFail($attachmentId);

    expect($attachment->disk)->toBe('local')
        ->and(strlen($attachment->checksum_sha256))->toBe(64);

    Storage::disk('local')->assertExists($attachment->storage_path);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($owner))
        ->get('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/attachments/'.$attachmentId)
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalHandoverTestToken($otherTenant))
        ->get('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/attachments/'.$attachmentId)
        ->assertNotFound();
});
