<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function bookingTestProperty(User $owner, array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => $owner->id,
        'title' => 'Booking test apartment',
        'monthly_price' => 3200,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
    ], $overrides));
}

function bookingTestToken(User $user): string
{
    return $user->createToken('booking-test')->plainTextToken;
}

it('requires authentication for requester and owner booking endpoints', function () {
    $this->postJson('/api/v1/bookings', ['property_id' => 1])->assertUnauthorized();
    $this->getJson('/api/v1/bookings')->assertUnauthorized();
    $this->getJson('/api/v1/bookings/1')->assertUnauthorized();
    $this->deleteJson('/api/v1/bookings/1')->assertUnauthorized();
    $this->getJson('/api/v1/owner/bookings')->assertUnauthorized();
    $this->patchJson('/api/v1/owner/bookings/1/approve')->assertUnauthorized();
});

it('rejects property-only bookings when a student listing has no configured monthly rent', function (): void {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'monthly_price' => null,
        'property_type' => 'student',
        'capacity' => 2,
        'housing_type' => 'girls',
    ]);
    $student = User::factory()->student()->create(['gender' => 'female']);

    $this->withToken(bookingTestToken($student))
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->assertDatabaseCount('bookings', 0);
});

it('allows students and tenants to create bookings and derives tenant_id from authentication', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $tenant = User::factory()->create();

    $this->withToken(bookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'duration_months' => 12,
            'notes' => 'Please contact me in the afternoon.',
            'tenant_id' => $tenant->id,
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.booking.status', 'pending')
        ->assertJsonPath('data.booking.property_id', $property->id)
        ->assertJsonMissingPath('data.booking.duration_months');

    $this->app['auth']->forgetGuards();

    $this->assertDatabaseHas('bookings', [
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'duration_months' => null,
    ]);

    $this->withToken(bookingTestToken($tenant))
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonMissingPath('data.booking.duration_months');

    $this->assertDatabaseHas('bookings', [
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending',
    ]);
});

it('creates a booking with only property_id and ignores legacy rental duration input', function (): void {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();

    $response = $this->withToken(bookingTestToken($student))
        ->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'duration_months' => 24,
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.booking.property_id', $property->id)
        ->assertJsonPath('data.booking.status', 'pending')
        ->assertJsonMissingPath('data.booking.duration_months');

    $bookingId = $response->json('data.booking.id');

    $this->assertDatabaseHas('bookings', [
        'id' => $bookingId,
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'duration_months' => null,
    ]);

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonMissingPath('data.0.duration_months');

    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($admin))
        ->getJson('/api/v1/admin/bookings')
        ->assertOk()
        ->assertJsonMissingPath('data.0.duration_months');

    $this->withToken(bookingTestToken($admin))
        ->getJson('/api/v1/admin/bookings/'.$bookingId)
        ->assertOk()
        ->assertJsonMissingPath('data.booking.duration_months');
});

it('allows an owner to rent another owners property and reveals owner contact only after approval', function () {
    $renter = User::factory()->owner()->create();
    $listingOwner = User::factory()->owner()->create(['phone' => '+201011119999']);
    $property = bookingTestProperty($listingOwner, [
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'address_description' => 'Near the university gate.',
    ]);
    $ownProperty = bookingTestProperty($renter, [
        'title' => 'My own listing',
    ]);
    $renterToken = bookingTestToken($renter);

    $this->withToken($renterToken)
        ->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.owner.full_name', $listingOwner->full_name)
        ->assertJsonMissingPath('data.0.owner.phone');

    $bookingResponse = $this->withToken($renterToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.booking.status', 'pending');

    $bookingId = $bookingResponse->json('data.booking.id');

    $this->withToken($renterToken)
        ->getJson('/api/v1/bookings/'.$bookingId)
        ->assertOk()
        ->assertJsonPath('data.booking.property.owner.full_name', $listingOwner->full_name)
        ->assertJsonPath('data.booking.property.owner.phone', null);

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($listingOwner))
        ->patchJson('/api/v1/owner/bookings/'.$bookingId.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    $this->app['auth']->forgetGuards();

    $this->withToken($renterToken)
        ->getJson('/api/v1/bookings/'.$bookingId)
        ->assertOk()
        ->assertJsonPath('data.booking.property.owner.full_name', $listingOwner->full_name)
        ->assertJsonPath('data.booking.property.owner.phone', '+201011119999')
        ->assertJsonPath('data.booking.property.location_visible', true);

    $this->withToken($renterToken)
        ->postJson('/api/v1/bookings', ['property_id' => $ownProperty->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');
});

it('allows students to book student housing but prevents tenants from booking it', function () {
    $owner = User::factory()->owner()->create();
    $studentHousing = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 3,
        'housing_type' => 'girls',
    ]);
    $student = User::factory()->student()->create(['gender' => 'female']);
    $tenant = User::factory()->create();

    $this->withToken(bookingTestToken($student))
        ->postJson('/api/v1/bookings', ['property_id' => $studentHousing->id])
        ->assertCreated();

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($tenant))
        ->postJson('/api/v1/bookings', ['property_id' => $studentHousing->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->assertDatabaseCount('bookings', 1);
});

it('hides student-property bookings from tenant booking history and details', function () {
    $owner = User::factory()->owner()->create();
    $studentHousing = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 2,
        'housing_type' => 'boys',
    ]);
    $tenant = User::factory()->create();
    $booking = Booking::query()->create([
        'property_id' => $studentHousing->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending',
    ]);
    $token = bookingTestToken($tenant);

    $this->withToken($token)
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertNotFound();
});

it('rejects missing, unapproved, unavailable and archived properties when creating bookings', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $token = bookingTestToken($student);

    $pending = bookingTestProperty($owner, [
        'status' => 'pending',
        'is_approved' => false,
    ]);
    $rented = bookingTestProperty($owner, [
        'availability_status' => 'rented',
    ]);
    $archived = bookingTestProperty($owner);
    $archived->delete();

    foreach ([999999, $pending->id, $rented->id, $archived->id] as $propertyId) {
        $this->withToken($token)
            ->postJson('/api/v1/bookings', ['property_id' => $propertyId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('property_id');
    }

    $this->assertDatabaseCount('bookings', 0);
});

it('lists only the current requester bookings and supports status filtering', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $otherStudent = User::factory()->student()->create();

    $pending = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $otherStudent->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings?status=pending')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $pending->id)
        ->assertJsonPath('data.0.property.id', $property->id)
        ->assertJsonPath('data.0.property.owner.full_name', $owner->full_name)
        ->assertJsonPath('meta.total', 1);
});

it('returns booking details and owner contact only to the requester', function () {
    $owner = User::factory()->owner()->create(['phone' => '+201011111111']);
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();

    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.id', $booking->id)
        ->assertJsonPath('data.booking.property.owner.full_name', $owner->full_name)
        ->assertJsonPath('data.booking.property.owner.phone', null)
        ->assertJsonMissingPath('data.booking.property.owner.email');
});

it('reveals the owner phone to the requester only after the owner approves the booking', function () {
    $owner = User::factory()->owner()->create(['phone' => '+201011111111']);
    $property = bookingTestProperty($owner, [
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'address_description' => 'Next to the university gate.',
        'latitude' => 31.034,
        'longitude' => 30.468,
    ]);
    $student = User::factory()->student()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    $studentToken = bookingTestToken($student);

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.property.owner.full_name', $owner->full_name)
        ->assertJsonPath('data.booking.property.owner.phone', null)
        ->assertJsonPath('data.booking.property.governorate', 'البحيرة')
        ->assertJsonPath('data.booking.property.governorate_value', 'Beheira')
        ->assertJsonPath('data.booking.property.city', 'قسم دمنهور')
        ->assertJsonPath('data.booking.property.city_value', 'Damanhur')
        ->assertJsonPath('data.booking.property.address_description', null)
        ->assertJsonPath('data.booking.property.latitude', null)
        ->assertJsonPath('data.booking.property.longitude', null)
        ->assertJsonPath('data.booking.property.location_visible', false);

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($owner))
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    $this->app['auth']->forgetGuards();

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved')
        ->assertJsonPath('data.booking.property.owner.phone', '+201011111111')
        ->assertJsonPath('data.booking.property.address_description', 'Next to the university gate.')
        ->assertJsonPath('data.booking.property.latitude', 31.034)
        ->assertJsonPath('data.booking.property.longitude', 30.468)
        ->assertJsonPath('data.booking.property.location_visible', true);

    $this->withToken($studentToken)
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.property.owner.phone', '+201011111111')
        ->assertJsonPath('data.0.property.address_description', 'Next to the university gate.')
        ->assertJsonPath('data.0.property.latitude', 31.034)
        ->assertJsonPath('data.0.property.longitude', 30.468)
        ->assertJsonPath('data.0.property.location_visible', true);
});

it('allows a broker to review and approve booking requests for their own listings', function () {
    $broker = User::factory()->broker()->create();
    $property = bookingTestProperty($broker, [
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'address_description' => 'Beside the main square.',
    ]);
    $student = User::factory()->student()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($broker))
        ->getJson('/api/v1/owner/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.property.governorate', 'البحيرة')
        ->assertJsonPath('data.0.property.governorate_value', 'Beheira')
        ->assertJsonPath('data.0.property.city', 'قسم دمنهور')
        ->assertJsonPath('data.0.property.city_value', 'Damanhur')
        ->assertJsonPath('data.0.property.address_description', 'Beside the main square.')
        ->assertJsonPath('data.0.property.location_visible', true);

    $this->withToken(bookingTestToken($broker))
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertOk()
        ->assertJsonPath('data.booking.property.address_description', 'Beside the main square.')
        ->assertJsonPath('data.booking.property.location_visible', true);

    expect($booking->fresh()->status)->toBe('approved');
});

it('does not allow a requester to read or cancel another users booking', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $otherStudent = User::factory()->student()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $otherStudent->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings/'.$booking->id)
        ->assertNotFound();

    $this->withToken(bookingTestToken($student))
        ->deleteJson('/api/v1/bookings/'.$booking->id)
        ->assertNotFound();

    expect($booking->fresh()->status)->toBe('pending');
});

it('lets the requester cancel pending bookings only', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $pending = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    $approved = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);
    $token = bookingTestToken($student);

    $this->withToken($token)
        ->deleteJson('/api/v1/bookings/'.$pending->id)
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->withToken($token)
        ->deleteJson('/api/v1/bookings/'.$approved->id)
        ->assertConflict();

    expect($pending->fresh()->status)->toBe('cancelled')
        ->and($approved->fresh()->status)->toBe('approved');
});

it('lists only bookings for the current owner and includes requester role and governorate', function () {
    $owner = User::factory()->owner()->create();
    $anotherOwner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $anotherProperty = bookingTestProperty($anotherOwner);
    $student = User::factory()->student()->create([
        'governorate' => 'Asyut',
        'phone' => '+201011111111',
    ]);
    $student->studentProfile()->create(['college' => 'Faculty of Computer Science']);

    $tenant = User::factory()->create([
        'governorate' => 'Cairo',
        'phone' => '+201022222222',
    ]);
    $otherTenant = User::factory()->create();

    $studentBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending',
    ]);
    Booking::query()->create([
        'property_id' => $anotherProperty->id,
        'tenant_id' => $otherTenant->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($owner))
        ->getJson('/api/v1/owner/bookings?status=pending&property_id='.$property->id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.tenant.id', $tenant->id)
        ->assertJsonPath('data.0.tenant.role', 'tenant')
        ->assertJsonPath('data.0.tenant.full_name', $tenant->full_name)
        ->assertJsonPath('data.0.tenant.gender', $tenant->gender)
        ->assertJsonPath('data.0.tenant.governorate', 'القاهرة')
        ->assertJsonPath('data.0.tenant.governorate_value', 'Cairo')
        ->assertJsonPath('data.0.tenant.phone', '+201022222222')
        ->assertJsonMissingPath('data.0.tenant.college')
        ->assertJsonPath('data.1.id', $studentBooking->id)
        ->assertJsonPath('data.1.tenant.id', $student->id)
        ->assertJsonPath('data.1.tenant.role', 'student')
        ->assertJsonPath('data.1.tenant.full_name', $student->full_name)
        ->assertJsonPath('data.1.tenant.gender', $student->gender)
        ->assertJsonPath('data.1.tenant.governorate', 'أسيوط')
        ->assertJsonPath('data.1.tenant.governorate_value', 'Asyut')
        ->assertJsonPath('data.1.tenant.phone', '+201011111111')
        ->assertJsonPath('data.1.tenant.college', 'Faculty of Computer Science')
        ->assertJsonMissingPath('data.0.duration_months')
        ->assertJsonMissingPath('data.1.duration_months')
        ->assertJsonPath('data.0.property.title', $property->title)
        ->assertJsonMissingPath('data.0.tenant.email')
        ->assertJsonPath('meta.total', 2);
});

it('marks a fully occupied regular apartment as rented after booking approval', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $student->studentProfile()->create(['college' => 'Faculty of Engineering']);
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($owner))
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.booking.status', 'approved')
        ->assertJsonPath('data.booking.tenant.role', 'student')
        ->assertJsonPath('data.booking.tenant.governorate', 'أسيوط')
        ->assertJsonPath('data.booking.tenant.governorate_value', $student->governorate)
        ->assertJsonPath('data.booking.tenant.college', 'Faculty of Engineering');

    expect($booking->fresh()->status)->toBe('approved')
        ->and($property->fresh()->availability_status)->toBe('rented');
});

it('lets the owner reject a pending booking', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $tenant = User::factory()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($owner))
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/reject')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'rejected');

    expect($booking->fresh()->status)->toBe('rejected');
});

it('does not let an owner view or decide bookings for another owners property', function () {
    $owner = User::factory()->owner()->create();
    $anotherOwner = User::factory()->owner()->create();
    $property = bookingTestProperty($anotherOwner);
    $student = User::factory()->student()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);

    $this->withToken(bookingTestToken($owner))
        ->getJson('/api/v1/owner/bookings')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->withToken(bookingTestToken($owner))
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/approve')
        ->assertNotFound();

    expect($booking->fresh()->status)->toBe('pending');
});

it('prevents a second owner decision after a booking has left pending', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner);
    $student = User::factory()->student()->create();
    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    $token = bookingTestToken($owner);

    $this->withToken($token)
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/approve')
        ->assertOk();

    $this->withToken($token)
        ->patchJson('/api/v1/owner/bookings/'.$booking->id.'/reject')
        ->assertConflict();

    expect($booking->fresh()->status)->toBe('approved');
});

it('allows owners and brokers to use the same requester booking routes while keeping student roles separate', function () {
    $owner = User::factory()->owner()->create();
    $broker = User::factory()->broker()->create();
    $student = User::factory()->student()->create();
    $listingOwner = User::factory()->owner()->create();
    $property = bookingTestProperty($listingOwner);

    $this->withToken(bookingTestToken($owner))
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $brokerToken = bookingTestToken($broker);

    $this->app['auth']->forgetGuards();

    $this->withToken($brokerToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated()
        ->assertJsonPath('data.booking.status', 'pending');

    $this->app['auth']->forgetGuards();

    $this->withToken($brokerToken)
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($admin))
        ->getJson('/api/v1/admin/bookings?role=owner')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.requester.role', 'broker');

    $this->app['auth']->forgetGuards();

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/owner/bookings')
        ->assertForbidden();
});

it('rejects invalid booking status filters', function () {
    $student = User::factory()->student()->create();

    $this->withToken(bookingTestToken($student))
        ->getJson('/api/v1/bookings?status=completed')
        ->assertUnprocessable();
});

it('deducts approved bookings from remaining student housing spots and prevents overbooking', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 2,
        'housing_type' => 'boys',
    ]);
    $firstStudent = User::factory()->student()->create(['gender' => 'male']);
    $secondStudent = User::factory()->student()->create(['gender' => 'male']);
    $thirdStudent = User::factory()->student()->create(['gender' => 'male']);

    $firstBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $firstStudent->id,
        'status' => 'pending',
    ]);
    $secondBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $secondStudent->id,
        'status' => 'pending',
    ]);
    $thirdBooking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $thirdStudent->id,
        'status' => 'pending',
    ]);

    $ownerToken = bookingTestToken($owner);

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$firstBooking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    expect($property->fresh()->availability_status)->toBe('available')
        ->and($property->bookings()->where('status', 'approved')->count())->toBe(1);

    $this->actingAs($firstStudent, 'sanctum')
        ->getJson('/api/v1/properties?capacity=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.capacity', 2)
        ->assertJsonPath('data.0.available_spots', 1);

    $this->actingAs($firstStudent, 'sanctum')
        ->getJson('/api/v1/properties?capacity=2')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect($property->fresh()->availability_status)->toBe('available');

    // Clear the student guard so the next request authenticates with the owner's bearer token.
    $this->app['auth']->forgetGuards();

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$secondBooking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    expect($property->fresh()->availability_status)->toBe('rented');

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/bookings/'.$thirdBooking->id.'/approve')
        ->assertConflict();

    expect($thirdBooking->fresh()->status)->toBe('pending')
        ->and($property->fresh()->availability_status)->toBe('rented');

    $this->withToken(bookingTestToken(User::factory()->student()->create()))
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');
});

it('rejects a new booking if old approved bookings already consumed every spot', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 1,
        'housing_type' => 'girls',
        // Simulate a legacy record whose availability flag was not synchronized.
        'availability_status' => 'available',
    ]);
    $existingStudent = User::factory()->student()->create(['gender' => 'female']);
    $newStudent = User::factory()->student()->create(['gender' => 'female']);

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $existingStudent->id,
        'status' => 'approved',
    ]);

    $this->withToken(bookingTestToken($newStudent))
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->assertDatabaseCount('bookings', 1);
});

it('prevents owners from reducing student housing capacity below approved occupancy', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 2,
        'housing_type' => 'boys',
    ]);

    foreach (range(1, 2) as $_) {
        $student = User::factory()->student()->create();

        Booking::query()->create([
            'property_id' => $property->id,
            'tenant_id' => $student->id,
            'status' => 'approved',
        ]);
    }

    $this->withToken(bookingTestToken($owner))
        ->patchJson('/api/v1/owner/properties/'.$property->id, [
            'capacity' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('capacity');

    expect((int) $property->fresh()->capacity)->toBe(2);
});

it('allows only one pending or approved booking per requester and property', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 3,
        'housing_type' => 'boys',
    ]);
    $student = User::factory()->student()->create(['gender' => 'male']);
    $studentToken = bookingTestToken($student);

    $this->withToken($studentToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertCreated();

    $this->withToken($studentToken)
        ->postJson('/api/v1/bookings', ['property_id' => $property->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->assertDatabaseCount('bookings', 1);
});

it('keeps a full property rented and refuses to mark it available until a place is freed', function () {
    $owner = User::factory()->owner()->create();
    $property = bookingTestProperty($owner, [
        'property_type' => 'student',
        'capacity' => 1,
        'housing_type' => 'girls',
        'availability_status' => 'available',
        'submitted_at' => null,
    ]);
    $student = User::factory()->student()->create();

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);

    $ownerToken = bookingTestToken($owner);

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id, ['capacity' => 1])
        ->assertOk()
        ->assertJsonPath('data.property.available_spots', 0)
        ->assertJsonPath('data.property.availability_status', 'rented');

    $this->withToken($ownerToken)
        ->patchJson('/api/v1/owner/properties/'.$property->id.'/availability', [
            'availability_status' => 'available',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('availability_status');

    expect($property->fresh()->availability_status)->toBe('rented');
});
