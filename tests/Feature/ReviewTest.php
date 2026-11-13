<?php

use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function reviewTestProperty(User $owner, array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => $owner->id,
        'title' => 'Review test apartment',
        'monthly_price' => 3500,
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

function reviewTestToken(User $user): string
{
    return $user->createToken('review-test')->plainTextToken;
}

function reviewTestBooking(Property $property, User $reviewer, string $status = 'approved'): Booking
{
    return Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $reviewer->id,
        'status' => $status,
    ]);
}

it('allows only authenticated students and tenants to submit a review for their approved booking', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);

    $this->postJson('/api/v1/bookings/'.$booking->id.'/review', [
        'rating' => 5,
        'comment' => 'الشقة نظيفة والتعامل ممتاز.',
    ])->assertUnauthorized();

    $this->withToken(reviewTestToken($student))
        ->postJson('/api/v1/bookings/'.$booking->id.'/review', [
            'rating' => 5,
            'comment' => 'الشقة نظيفة والتعامل ممتاز.',
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.review.rating', 5)
        ->assertJsonPath('data.review.status', 'pending');

    $this->assertDatabaseHas('reviews', [
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 5,
        'status' => 'pending',
    ]);
});

it('returns a review eligibility status for the current booking owner only', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $otherStudent = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);

    $this->withToken(reviewTestToken($student))
        ->getJson('/api/v1/bookings/'.$booking->id.'/review')
        ->assertOk()
        ->assertJsonPath('data.can_review', true)
        ->assertJsonPath('data.review', null);

    // Sanctum's resolved guard is cached between requests in the same test.
    $this->app['auth']->forgetGuards();

    $this->withToken(reviewTestToken($otherStudent))
        ->getJson('/api/v1/bookings/'.$booking->id.'/review')
        ->assertNotFound();
});

it('rejects reviews for bookings that were not approved or properties that are no longer approved', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $pendingBooking = reviewTestBooking($property, $student, 'pending');

    $this->withToken(reviewTestToken($student))
        ->postJson('/api/v1/bookings/'.$pendingBooking->id.'/review', ['rating' => 4])
        ->assertConflict();

    $approvedBooking = reviewTestBooking($property, $student);
    $property->forceFill(['status' => 'cancelled', 'is_approved' => false])->save();

    $this->withToken(reviewTestToken($student))
        ->postJson('/api/v1/bookings/'.$approvedBooking->id.'/review', ['rating' => 4])
        ->assertConflict();

    $this->assertDatabaseCount('reviews', 0);
});

it('enforces one review per renter per property even when the renter has multiple approved bookings', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $firstBooking = reviewTestBooking($property, $student);
    $secondBooking = reviewTestBooking($property, $student);

    $this->withToken(reviewTestToken($student))
        ->postJson('/api/v1/bookings/'.$firstBooking->id.'/review', ['rating' => 4])
        ->assertCreated();

    $this->withToken(reviewTestToken($student))
        ->postJson('/api/v1/bookings/'.$secondBooking->id.'/review', ['rating' => 5])
        ->assertConflict();

    $this->assertDatabaseCount('reviews', 1);
});

it('validates the one-to-five rating and optional comment length', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);
    $token = reviewTestToken($student);

    $this->withToken($token)
        ->postJson('/api/v1/bookings/'.$booking->id.'/review', ['rating' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rating');

    $this->withToken($token)
        ->postJson('/api/v1/bookings/'.$booking->id.'/review', [
            'rating' => 6,
            'comment' => str_repeat('a', 2001),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rating', 'comment']);
});

it('shows only approved reviews publicly and returns the approved average and count', function (): void {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $tenant = User::factory()->create();
    $property = reviewTestProperty($owner);
    $studentBooking = reviewTestBooking($property, $student);
    $tenantBooking = reviewTestBooking($property, $tenant);

    Review::query()->create([
        'booking_id' => $studentBooking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 5,
        'comment' => 'Excellent',
        'status' => 'approved',
    ]);

    Review::query()->create([
        'booking_id' => $tenantBooking->id,
        'property_id' => $property->id,
        'user_id' => $tenant->id,
        'rating' => 1,
        'comment' => 'Pending review',
        'status' => 'pending',
    ]);

    $this->getJson('/api/v1/properties/'.$property->id.'/reviews')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rating', 5)
        ->assertJsonPath('summary.average', 5)
        ->assertJsonPath('summary.count', 1);

    $this->getJson('/api/v1/properties')
        ->assertOk()
        ->assertJsonPath('data.0.rating_summary.average', 5)
        ->assertJsonPath('data.0.rating_summary.count', 1);
});

it('allows administrators to approve pending reviews and makes them publicly visible', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);
    $review = Review::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 4,
        'comment' => 'Good apartment.',
        'status' => 'pending',
    ]);

    $this->getJson('/api/v1/admin/reviews')->assertUnauthorized();

    $this->withToken(reviewTestToken($admin))
        ->getJson('/api/v1/admin/reviews?status=pending')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $review->id)
        ->assertJsonPath('data.0.reviewer.full_name', $student->full_name);

    $this->withToken(reviewTestToken($admin))
        ->postJson('/api/v1/admin/reviews/'.$review->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.review.status', 'approved');

    $this->assertDatabaseHas('reviews', [
        'id' => $review->id,
        'status' => 'approved',
        'reviewed_by_admin_id' => $admin->id,
    ]);

    $this->getJson('/api/v1/properties/'.$property->id.'/reviews')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('summary.average', 4);
});

it('requires a reason when an administrator rejects a review and hides it publicly', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);
    $review = Review::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 2,
        'comment' => 'Needs review.',
        'status' => 'pending',
    ]);
    $token = reviewTestToken($admin);

    $this->withToken($token)
        ->postJson('/api/v1/admin/reviews/'.$review->id.'/reject', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->withToken($token)
        ->postJson('/api/v1/admin/reviews/'.$review->id.'/reject', [
            'reason' => 'يتضمن محتوى مخالفًا لسياسة النشر.',
        ])
        ->assertOk()
        ->assertJsonPath('data.review.status', 'rejected')
        ->assertJsonPath('data.review.rejection_reason', 'يتضمن محتوى مخالفًا لسياسة النشر.');

    $this->getJson('/api/v1/properties/'.$property->id.'/reviews')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('summary.count', 0);
});

it('does not allow owners to submit reviews or administrators to moderate another status twice', function (): void {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
    $student = User::factory()->student()->create();
    $property = reviewTestProperty($owner);
    $booking = reviewTestBooking($property, $student);
    $review = Review::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 4,
        'status' => 'approved',
    ]);

    $this->withToken(reviewTestToken($owner))
        ->postJson('/api/v1/bookings/'.$booking->id.'/review', ['rating' => 5])
        ->assertForbidden();

    $broker = User::factory()->broker()->create();

    $this->app['auth']->forgetGuards();

    $this->withToken(reviewTestToken($broker))
        ->postJson('/api/v1/bookings/'.$booking->id.'/review', ['rating' => 5])
        ->assertForbidden();

    // Reset the cached user identity before authenticating the admin token.
    $this->app['auth']->forgetGuards();

    $this->withToken(reviewTestToken($admin))
        ->postJson('/api/v1/admin/reviews/'.$review->id.'/approve')
        ->assertConflict();
});
