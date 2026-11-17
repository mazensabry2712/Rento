<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function rentalLifecycleProperty(User $owner): Property
{
    return Property::query()->create([
        'user_id' => $owner->id,
        'title' => 'Rental lifecycle property',
        'monthly_price' => 3500,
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
    ]);
}

function rentalLifecycleBooking(Property $property, User $tenant, array $overrides = []): Booking
{
    return Booking::query()->create(array_merge([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'approved',
        'beds_count' => 1,
        'rent_snapshot' => [
            'amount' => 3500,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 3500,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => ['amount' => 3500, 'currency' => 'EGP'],
    ], $overrides));
}

function rentalLifecycleToken(User $user): string
{
    return $user->createToken('rental-lifecycle-test')->plainTextToken;
}

it('creates a separate rental proposal from an approved booking and snapshots the agreed rent and deposit', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalLifecycleProperty($owner);
    $booking = rentalLifecycleBooking($property, $tenant);
    $ownerToken = rentalLifecycleToken($owner);

    $response = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(5)->toDateString(),
            'ends_on' => now()->addMonths(6)->toDateString(),
            'notes' => 'Move-in after 5 PM.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rental.status', 'pending_confirmation')
        ->assertJsonPath('data.rental.booking_id', $booking->id)
        ->assertJsonPath('data.rental.rent.amount', 3500)
        ->assertJsonPath('data.rental.deposit.amount', 3500);

    $rentalId = $response->json('data.rental.id');

    $this->assertDatabaseHas('rentals', [
        'id' => $rentalId,
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending_confirmation',
    ]);

    expect($booking->fresh()->status)->toBe('approved');
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('commission_entries', 0);
});

it('allows only the renter to confirm or decline a pending proposal', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $otherTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalLifecycleProperty($owner);
    $booking = rentalLifecycleBooking($property, $tenant);
    $rental = Rental::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $owner->id,
        'status' => 'pending_confirmation',
        'starts_on' => now()->addDays(2)->toDateString(),
        'rent_snapshot' => $booking->rent_snapshot,
        'deposit_snapshot' => $booking->deposit_snapshot,
    ]);

    $this->withToken(rentalLifecycleToken($otherTenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/confirm')
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/confirm')
        ->assertOk()
        ->assertJsonPath('data.rental.status', 'confirmed');

    expect($rental->fresh()->confirmed_at)->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/decline')
        ->assertStatus(409);
});

it('rejects proposals from non-approved bookings, foreign owners and duplicate booking rentals', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $otherOwner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalLifecycleProperty($owner);
    $otherProperty = rentalLifecycleProperty($otherOwner);
    $booking = rentalLifecycleBooking($property, $tenant);
    $pendingBooking = rentalLifecycleBooking($property, User::factory()->create(['role' => 'tenant', 'status' => 'approved']), [
        'status' => 'pending',
    ]);
    $payload = ['starts_on' => now()->addDays(2)->toDateString()];

    $this->withToken(rentalLifecycleToken($otherOwner))
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', $payload)
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($owner))
        ->postJson('/api/v1/owner/bookings/'.$pendingBooking->id.'/rental', $payload)
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($owner))
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', $payload)
        ->assertCreated();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($owner))
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', $payload)
        ->assertStatus(409);
});

it('validates rental dates and lets the owner cancel only an unconfirmed proposal', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalLifecycleProperty($owner);
    $booking = rentalLifecycleBooking($property, $tenant);
    $ownerToken = rentalLifecycleToken($owner);

    $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(5)->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ends_on');

    $this->app['auth']->forgetGuards();

    $response = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(5)->toDateString(),
        ])
        ->assertCreated();

    $rentalId = $response->json('data.rental.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/rentals/'.$rentalId.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.rental.status', 'cancelled');

    expect(Rental::query()->findOrFail($rentalId)->cancelled_at)->not->toBeNull();
});


it('retains a declined proposal and allows a replacement proposal for the same approved booking', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalLifecycleProperty($owner);
    $booking = rentalLifecycleBooking($property, $tenant);
    $ownerToken = rentalLifecycleToken($owner);

    $first = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(3)->toDateString(),
        ])
        ->assertCreated();

    $firstRentalId = $first->json('data.rental.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalLifecycleToken($tenant))
        ->postJson('/api/v1/rentals/'.$firstRentalId.'/decline')
        ->assertOk()
        ->assertJsonPath('data.rental.status', 'declined');

    $this->app['auth']->forgetGuards();

    $second = $this->withToken($ownerToken)
        ->postJson('/api/v1/owner/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(7)->toDateString(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.rental.status', 'pending_confirmation');

    expect(Rental::query()->where('booking_id', $booking->id)->count())->toBe(2)
        ->and(Rental::query()->findOrFail($firstRentalId)->status)->toBe('declined')
        ->and(Rental::query()->findOrFail($second->json('data.rental.id'))->status)->toBe('pending_confirmation');
});
