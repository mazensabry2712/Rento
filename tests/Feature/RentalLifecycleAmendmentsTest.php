<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\Rental;
use App\Models\User;
use App\Services\RentalLifecycleService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

uses(LazilyRefreshDatabase::class);

function rentalPhase3Property(User $owner): Property
{
    return Property::query()->create([
        'user_id' => $owner->id,
        'title' => 'Rental phase three property',
        'monthly_price' => 3800,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'capacity' => 1,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'rented',
    ]);
}

function rentalPhase3Booking(Property $property, User $tenant): Booking
{
    return Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'approved',
        'beds_count' => 1,
        'rent_snapshot' => [
            'amount' => 3800,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 3800,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => ['amount' => 1200, 'currency' => 'EGP'],
    ]);
}

function rentalPhase3Rental(
    Property $property,
    Booking $booking,
    User $owner,
    string $status = 'confirmed',
    bool $withEndDate = true,
): Rental {
    return Rental::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $booking->tenant_id,
        'created_by_user_id' => $owner->id,
        'status' => $status,
        'starts_on' => now()->subDay()->toDateString(),
        'ends_on' => $withEndDate ? now()->addDays(20)->toDateString() : null,
        'rent_snapshot' => $booking->rent_snapshot,
        'deposit_snapshot' => $booking->deposit_snapshot,
    ]);
}

function rentalPhase3Token(User $user): string
{
    return $user->createToken('rental-phase-three-test')->plainTextToken;
}

it('releases occupancy only after the other party accepts a confirmed pre-check-in cancellation', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $otherTenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $rental = rentalPhase3Rental($property, $booking, $owner);

    $response = $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests', [
            'reason' => 'The move-in date no longer works for me.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.cancellation_request.status', 'pending');

    $cancellationId = $response->json('data.cancellation_request.id');

    expect($property->fresh()->availability_status)->toBe('rented')
        ->and($booking->fresh()->occupancy_released_at)->toBeNull()
        ->and($rental->fresh()->status)->toBe('confirmed');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->getJson('/api/v1/rentals/'.$rental->id)
        ->assertOk()
        ->assertJsonPath('data.rental.cancellation_requests.0.id', $cancellationId)
        ->assertJsonPath('data.rental.cancellation_requests.0.status', 'pending');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-in', [
            'checklist' => [
                'cleanliness' => 'clean',
                'keys_handed_over' => true,
                'furniture_present' => true,
                'appliances_working' => true,
            ],
        ])
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests', [
            'reason' => 'Duplicate request.',
        ])
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($otherTenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests', [
            'reason' => 'I am not a party to this rental.',
        ])
        ->assertNotFound();

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests/'.$cancellationId.'/accept')
        ->assertOk()
        ->assertJsonPath('data.cancellation_request.status', 'accepted');

    expect($rental->fresh()->status)->toBe('cancelled')
        ->and($rental->fresh()->cancelled_at)->not->toBeNull()
        ->and($booking->fresh()->status)->toBe('approved')
        ->and($booking->fresh()->occupancy_released_at)->not->toBeNull()
        ->and($property->fresh()->availability_status)->toBe('available');
});

it('keeps a confirmed rental and its occupancy when cancellation is declined or withdrawn', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $rental = rentalPhase3Rental($property, $booking, $owner);

    $first = $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests', [
            'reason' => 'The owner needs the unit back.',
        ])
        ->assertCreated();
    $firstId = $first->json('data.cancellation_request.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests/'.$firstId.'/decline', [
            'notes' => 'I still need the agreed accommodation.',
        ])
        ->assertOk()
        ->assertJsonPath('data.cancellation_request.status', 'declined');

    expect($rental->fresh()->status)->toBe('confirmed')
        ->and($booking->fresh()->occupancy_released_at)->toBeNull()
        ->and($property->fresh()->availability_status)->toBe('rented');

    $this->app['auth']->forgetGuards();

    $second = $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests', [
            'reason' => 'Requesting cancellation again after discussion.',
        ])
        ->assertCreated();
    $secondId = $second->json('data.cancellation_request.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests/'.$secondId.'/withdraw')
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/cancellation-requests/'.$secondId.'/withdraw')
        ->assertOk()
        ->assertJsonPath('data.cancellation_request.status', 'withdrawn');

    expect($rental->fresh()->status)->toBe('confirmed')
        ->and($booking->fresh()->occupancy_released_at)->toBeNull()
        ->and($property->fresh()->availability_status)->toBe('rented');
});

it('requires renter acceptance for an owner renewal and blocks check-out while the renewal is pending', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $rental = rentalPhase3Rental($property, $booking, $owner, 'active');
    $rental->forceFill(['checked_in_at' => now()])->save();
    $originalEndDate = $rental->ends_on->toDateString();
    $proposedEndDate = now()->addDays(50)->toDateString();

    $response = $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests', [
            'new_ends_on' => $proposedEndDate,
            'notes' => 'Extend the existing stay.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.renewal_request.status', 'pending')
        ->assertJsonPath('data.renewal_request.previous_ends_on', $originalEndDate)
        ->assertJsonPath('data.renewal_request.proposed_ends_on', $proposedEndDate);

    $renewalId = $response->json('data.renewal_request.id');

    expect($rental->fresh()->ends_on->toDateString())->toBe($originalEndDate);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-out', [
            'checklist' => [
                'cleanliness' => 'clean',
                'keys_returned' => true,
                'furniture_complete' => true,
                'damages_reported' => false,
            ],
        ])
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests/'.$renewalId.'/accept', [
            'notes' => 'Extension accepted.',
        ])
        ->assertOk()
        ->assertJsonPath('data.renewal_request.status', 'accepted');

    expect($rental->fresh()->status)->toBe('active')
        ->and($rental->fresh()->ends_on->toDateString())->toBe($proposedEndDate)
        ->and($rental->fresh()->rent_snapshot['amount'])->toBe(3800);

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/check-out', [
            'checklist' => [
                'cleanliness' => 'clean',
                'keys_returned' => true,
                'furniture_complete' => true,
                'damages_reported' => false,
            ],
        ])
        ->assertCreated();
});

it('keeps the agreed end date unchanged when a renewal is declined or withdrawn', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $rental = rentalPhase3Rental($property, $booking, $owner, 'active');
    $rental->forceFill(['checked_in_at' => now()])->save();
    $originalEndDate = $rental->ends_on->toDateString();

    $first = $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests', [
            'new_ends_on' => now()->addDays(40)->toDateString(),
        ])
        ->assertCreated();
    $firstId = $first->json('data.renewal_request.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests/'.$firstId.'/decline', [
            'notes' => 'I cannot agree to the proposed date.',
        ])
        ->assertOk()
        ->assertJsonPath('data.renewal_request.status', 'declined');

    expect($rental->fresh()->ends_on->toDateString())->toBe($originalEndDate);

    $this->app['auth']->forgetGuards();

    $second = $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests', [
            'new_ends_on' => now()->addDays(55)->toDateString(),
        ])
        ->assertCreated();
    $secondId = $second->json('data.renewal_request.id');

    $this->app['auth']->forgetGuards();

    $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$rental->id.'/renewal-requests/'.$secondId.'/withdraw')
        ->assertOk()
        ->assertJsonPath('data.renewal_request.status', 'withdrawn');

    expect($rental->fresh()->status)->toBe('active')
        ->and($rental->fresh()->ends_on->toDateString())->toBe($originalEndDate);
});

it('does not allow cancellation after check-in or renewal without a finite future end date', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $activeRental = rentalPhase3Rental($property, $booking, $owner, 'active');
    $activeRental->forceFill(['checked_in_at' => now()])->save();

    $this->withToken(rentalPhase3Token($tenant))
        ->postJson('/api/v1/rentals/'.$activeRental->id.'/cancellation-requests', [
            'reason' => 'Please cancel my active rental.',
        ])
        ->assertStatus(409);

    $this->app['auth']->forgetGuards();

    $noEndBooking = rentalPhase3Booking($property, User::factory()->create(['role' => 'tenant', 'status' => 'approved']));
    $noEndRental = rentalPhase3Rental($property, $noEndBooking, $owner, 'active', false);
    $noEndRental->forceFill(['checked_in_at' => now()])->save();

    $this->withToken(rentalPhase3Token($owner))
        ->postJson('/api/v1/rentals/'.$noEndRental->id.'/renewal-requests', [
            'new_ends_on' => now()->addDays(30)->toDateString(),
        ])
        ->assertStatus(409);

    expect($activeRental->fresh()->status)->toBe('active')
        ->and($noEndRental->fresh()->ends_on)->toBeNull();
});

it('does not allow a new rental proposal from a booking whose occupancy was released after mutual cancellation', function (): void {
    $owner = User::factory()->owner()->create(['status' => 'approved']);
    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'approved']);
    $property = rentalPhase3Property($owner);
    $booking = rentalPhase3Booking($property, $tenant);
    $rental = rentalPhase3Rental($property, $booking, $owner);
    $service = app(RentalLifecycleService::class);

    $cancellation = $service->requestCancellation(
        $rental,
        $tenant,
        'The agreed move-in is no longer possible.',
        false,
    );

    $service->respondToCancellation($rental, $cancellation, $owner, true, null, true);

    expect($booking->fresh()->occupancy_released_at)->not->toBeNull()
        ->and($rental->fresh()->status)->toBe('cancelled');

    expect(fn () => $service->propose($booking->fresh(), $owner, [
        'starts_on' => now()->addDay()->toDateString(),
    ]))->toThrow(ConflictHttpException::class);

    expect($booking->rentals()->count())->toBe(1);
});
