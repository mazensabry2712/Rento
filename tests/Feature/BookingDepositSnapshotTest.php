<?php

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('keeps the fixed deposit amount and terms unchanged in a booking after the owner edits the property', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $ownerToken = $owner->createToken('deposit-owner')->plainTextToken;
    $studentToken = $student->createToken('deposit-student')->plainTextToken;

    $property = $owner->properties()->create([
        'title' => 'Apartment with deposit snapshot',
        'monthly_price' => 3000,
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
        'availability_status' => 'available',
        'deposit_amount' => 1500,
        'deposit_is_offer' => true,
        'deposit_terms' => 'Original deposit terms.',
    ]);

    $response = $this->withToken($studentToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.booking.deposit.amount', 1500)
        ->assertJsonPath('data.booking.deposit.currency', 'EGP')
        ->assertJsonPath('data.booking.deposit.terms', 'Original deposit terms.');

    $bookingId = $response->json('data.booking.id');

    $property->forceFill([
        'monthly_price' => 4000,
        'deposit_amount' => 2200,
        'deposit_terms' => 'Updated property terms.',
    ])->save();

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings/'.$bookingId)
        ->assertOk()
        ->assertJsonPath('data.booking.property.deposit.amount', 1500)
        ->assertJsonPath('data.booking.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.booking.property.deposit.terms', 'Original deposit terms.');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->getJson('/api/v1/owner/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.property.deposit.amount', 1500)
        ->assertJsonPath('data.0.property.deposit.terms', 'Original deposit terms.');

    $this->assertDatabaseHas('bookings', [
        'id' => $bookingId,
        'deposit_snapshot->amount' => 1500,
    ]);

    expect((float) Booking::query()->findOrFail($bookingId)->deposit_snapshot['amount'])->toBe(1500.0);
});

it('normalizes legacy deposit snapshots in requester and owner booking APIs', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();

    $ownerToken = $owner->createToken('legacy-deposit-owner')->plainTextToken;
    $studentToken = $student->createToken('legacy-deposit-student')->plainTextToken;

    $property = $owner->properties()->create([
        'title' => 'Apartment with historical deposit',
        'monthly_price' => 3000,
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
        'availability_status' => 'available',
        'deposit_amount' => 3000,
        'deposit_terms' => 'Current property terms.',
    ]);

    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'deposit_snapshot' => [
            'enabled' => true,
            'calculation_type' => 'percentage',
            'value' => 50,
            'value_unit' => 'percentage',
            'basis' => 'property',
            'amount' => 1500,
            'currency' => 'EGP',
            'refundable' => true,
            'terms' => 'Legacy booking terms.',
            'installments' => [
                ['label' => 'One payment', 'percentage' => 100, 'amount' => 1500],
            ],
        ],
    ]);

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.property.deposit.amount', 1500)
        ->assertJsonPath('data.booking.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.booking.property.deposit.terms', 'Legacy booking terms.')
        ->assertJsonMissingPath('data.booking.property.deposit.enabled')
        ->assertJsonMissingPath('data.booking.property.deposit.installments');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->getJson('/api/v1/owner/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.property.deposit.amount', 1500)
        ->assertJsonPath('data.0.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.0.property.deposit.terms', 'Legacy booking terms.')
        ->assertJsonMissingPath('data.0.property.deposit.enabled')
        ->assertJsonMissingPath('data.0.property.deposit.installments');

    $storedSnapshot = Booking::query()->findOrFail($booking->id)->deposit_snapshot;

    expect((float) $storedSnapshot['amount'])->toBe(1500.0)
        ->and($storedSnapshot['installments'][0]['amount'])->toBe(1500);
});
