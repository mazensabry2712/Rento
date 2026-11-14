<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('keeps the deposit amount and terms unchanged in a booking after the owner edits the property', function (): void {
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
        'deposit_enabled' => true,
        'deposit_calculation_type' => 'percentage',
        'deposit_value' => 50,
        'deposit_basis' => 'per_person',
        'deposit_installments' => [
            ['label' => 'At agreement', 'percentage' => 30],
            ['label' => 'At handover', 'percentage' => 70],
        ],
        'deposit_refundable' => true,
        'deposit_terms' => 'Refunded after inspection and settlement.',
    ]);

    $response = $this->withToken($studentToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.booking.deposit.enabled', true)
        ->assertJsonPath('data.booking.deposit.amount', 1500)
        ->assertJsonPath('data.booking.deposit.installments.0.amount', 450)
        ->assertJsonPath('data.booking.deposit.installments.1.amount', 1050);

    $bookingId = $response->json('data.booking.id');

    $property->forceFill([
        'monthly_price' => 4000,
        'deposit_value' => 75,
        'deposit_basis' => 'property',
        'deposit_terms' => 'Updated after the booking was submitted.',
    ])->save();

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings/'.$bookingId)
        ->assertOk()
        ->assertJsonPath('data.booking.property.deposit.amount', 1500)
        ->assertJsonPath('data.booking.property.deposit.basis', 'per_person')
        ->assertJsonPath('data.booking.property.deposit.installments.0.amount', 450)
        ->assertJsonPath('data.booking.property.deposit.terms', 'Refunded after inspection and settlement.');

    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->getJson('/api/v1/owner/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.property.deposit.amount', 1500)
        ->assertJsonPath('data.0.property.deposit.basis', 'per_person');

    $this->assertDatabaseHas('bookings', [
        'id' => $bookingId,
        'deposit_snapshot->amount' => 1500,
    ]);

    expect((float) Booking::query()->findOrFail($bookingId)->deposit_snapshot['amount'])->toBe(1500.0);
});
