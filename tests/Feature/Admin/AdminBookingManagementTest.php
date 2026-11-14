<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminBookingToken(): string
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    return $admin->createToken('admin-bookings-test')->plainTextToken;
}

it('returns global booking status totals and complete admin booking summaries', function (): void {
    $owner = User::factory()->owner()->create([
        'full_name' => 'Booking Listing Owner',
        'phone' => '+201012345678',
    ]);
    $student = User::factory()->student()->create([
        'governorate' => 'Beheira',
        'phone' => '+201099900011',
    ]);
    $property = Property::factory()->student('girls', 4)->create([
        'user_id' => $owner->id,
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
    ]);

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => User::factory()->student()->create()->id,
        'status' => 'approved',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => User::factory()->student()->create()->id,
        'status' => 'pending',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => User::factory()->create(['role' => 'tenant'])->id,
        'status' => 'rejected',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => User::factory()->create(['role' => 'tenant'])->id,
        'status' => 'cancelled',
    ]);

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
        'notes' => 'Contact after 5 PM.',
        'created_at' => now()->addMinute(),
    ]);

    $this->withToken(adminBookingToken())
        ->getJson('/api/v1/admin/bookings')
        ->assertOk()
        ->assertJsonPath('summary.total', 5)
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.approved', 2)
        ->assertJsonPath('summary.rejected', 1)
        ->assertJsonPath('summary.cancelled', 1)
        ->assertJsonPath('data.0.requester.phone', '+201099900011')
        ->assertJsonPath('data.0.requester.governorate', 'البحيرة')
        ->assertJsonPath('data.0.property.governorate', 'البحيرة')
        ->assertJsonPath('data.0.property.city', 'قسم دمنهور')
        ->assertJsonPath('data.0.property.capacity', 4)
        ->assertJsonPath('data.0.property.approved_bookings_count', 2)
        ->assertJsonPath('data.0.property.available_spots', 2)
        ->assertJsonPath('data.0.owner.phone', '+201012345678');
});

it('filters bookings by requester role, property location, status and request dates', function (): void {
    $owner = User::factory()->owner()->create();
    $broker = User::factory()->broker()->create();
    $student = User::factory()->student()->create();
    $tenant = User::factory()->create(['role' => 'tenant']);

    $asyutProperty = Property::factory()->create([
        'user_id' => $owner->id,
        'governorate' => 'Asyut',
        'city' => 'Assuit',
    ]);
    $beheiraProperty = Property::factory()->create([
        'user_id' => $owner->id,
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
    ]);

    $matching = Booking::query()->create([
        'property_id' => $asyutProperty->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'created_at' => now()->startOfDay(),
    ]);
    Booking::query()->create([
        'property_id' => $beheiraProperty->id,
        'tenant_id' => $tenant->id,
        'status' => 'approved',
    ]);
    Booking::query()->create([
        'property_id' => $asyutProperty->id,
        'tenant_id' => $broker->id,
        'status' => 'pending',
    ]);

    $this->withToken(adminBookingToken())
        ->getJson('/api/v1/admin/bookings?'.http_build_query([
            'status' => 'pending',
            'role' => 'student',
            'governorate' => 'Asyut',
            'city' => 'Assuit',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);
});

it('treats owner requester filtering as owner and broker and supports broker-only filtering', function (): void {
    $owner = User::factory()->owner()->create();
    $broker = User::factory()->broker()->create();
    $property = Property::factory()->create([
        'user_id' => User::factory()->owner()->create()->id,
    ]);

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $owner->id,
        'status' => 'pending',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $broker->id,
        'status' => 'pending',
    ]);

    $token = adminBookingToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?role=owner')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?role=broker')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.requester.role', 'broker');
});

it('searches bookings by booking ID, requester phone, property code and owner phone', function (): void {
    $owner = User::factory()->owner()->create([
        'phone' => '+201055501010',
    ]);
    $student = User::factory()->student()->create([
        'phone' => '+201055502020',
        'email' => 'booking-search@example.test',
    ]);
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Unique Booking Search Apartment',
    ]);
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    $token = adminBookingToken();

    foreach ([$booking->id, '+201055502020', $property->code, '+201055501010'] as $term) {
        $this->withToken($token)
            ->getJson('/api/v1/admin/bookings?search='.urlencode((string) $term))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $booking->id);
    }
});

it('returns expanded owner, requester and property details for an individual booking', function (): void {
    $owner = User::factory()->broker()->create([
        'full_name' => 'Detailed Listing Manager',
        'email' => 'manager-booking@example.test',
        'phone' => '+201033344455',
    ]);
    $student = User::factory()->student()->create([
        'governorate' => 'Beheira',
    ]);
    $property = Property::factory()->student('boys', 3)->create([
        'user_id' => $owner->id,
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'has_elevator' => true,
        'floor_number' => 2,
    ]);
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'notes' => 'I would like to visit this weekend.',
        'deposit_snapshot' => [
            'enabled' => true,
            'calculation_type' => 'percentage',
            'value' => 50,
            'value_unit' => 'percentage',
            'basis' => 'property',
            'amount' => 1500,
            'currency' => 'EGP',
            'refundable' => true,
            'terms' => 'Refunded after inspection.',
            'installments' => [
                ['label' => 'At agreement', 'percentage' => 100, 'amount' => 1500],
            ],
        ],
    ]);

    $this->withToken(adminBookingToken())
        ->getJson('/api/v1/admin/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.id', $booking->id)
        ->assertJsonPath('data.booking.status', 'pending')
        ->assertJsonPath('data.booking.notes', 'I would like to visit this weekend.')
        ->assertJsonPath('data.booking.requester.name', $student->full_name)
        ->assertJsonPath('data.booking.property.code', $property->code)
        ->assertJsonPath('data.booking.property.capacity', 3)
        ->assertJsonPath('data.booking.property.has_elevator', true)
        ->assertJsonPath('data.booking.property.floor_number', 2)
        ->assertJsonMissingPath('data.booking.property.deposit.enabled')
        ->assertJsonMissingPath('data.booking.property.deposit.installments')
        ->assertJsonPath('data.booking.property.deposit.amount', 1500)
        ->assertJsonPath('data.booking.property.deposit.currency', 'EGP')
        ->assertJsonPath('data.booking.property.deposit.terms', 'Refunded after inspection.')

        ->assertJsonPath('data.booking.owner.name', 'Detailed Listing Manager')
        ->assertJsonPath('data.booking.owner.email', 'manager-booking@example.test')
        ->assertJsonPath('data.booking.owner.phone', '+201033344455');
});

it('rejects invalid booking filters instead of silently broadening the admin inbox', function (): void {
    $token = adminBookingToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?status=unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?role=admin')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?from=2026-11-13&to=2026-11-12')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->withToken($token)
        ->getJson('/api/v1/admin/bookings?governorate=Asyut&city=Damanhur')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('city');
});

it('keeps admin booking endpoints unavailable to guests and non-admin users', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create([
        'user_id' => $owner->id,
    ]);
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => User::factory()->student()->create()->id,
        'status' => 'pending',
    ]);

    $this->getJson('/api/v1/admin/bookings')->assertUnauthorized();
    $this->getJson('/api/v1/admin/bookings/'.$booking->id)->assertUnauthorized();

    $this->withToken($owner->createToken('non-admin-bookings')->plainTextToken)
        ->getJson('/api/v1/admin/bookings')
        ->assertForbidden();

    $this->withToken($owner->createToken('non-admin-booking-detail')->plainTextToken)
        ->getJson('/api/v1/admin/bookings/'.$booking->id)
        ->assertForbidden();
});
