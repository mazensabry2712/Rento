<?php

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminPropertyToken(): string
{
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    return $admin->createToken('admin-properties-test')->plainTextToken;
}

it('filters admin property listings by location, price and creation dates', function (): void {
    $owner = User::factory()->owner()->create();
    $token = adminPropertyToken();
    $today = now()->toDateString();

    $matching = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Matching Asyut Apartment',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'monthly_price' => 3000,
        'created_at' => now()->startOfDay(),
    ]);

    Property::factory()->create([
        'user_id' => $owner->id,
        'governorate' => 'Cairo',
        'city' => 'Nasr City',
        'monthly_price' => 3000,
        'created_at' => now(),
    ]);

    Property::factory()->create([
        'user_id' => $owner->id,
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'monthly_price' => 5000,
        'created_at' => now(),
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?'.http_build_query([
            'status' => 'all',
            'governorate' => 'Asyut',
            'city' => 'Assuit',
            'min_price' => 2000,
            'max_price' => 4000,
            'from' => $today,
            'to' => $today,
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);
});

it('distinguishes drafts from submitted pending properties and returns global status totals', function (): void {
    $owner = User::factory()->owner()->create();
    $token = adminPropertyToken();

    Property::factory()->pending()->create([
        'user_id' => $owner->id,
        'submitted_at' => null,
    ]);

    Property::factory()->pending()->create([
        'user_id' => $owner->id,
        'submitted_at' => now(),
    ]);

    Property::factory()->create([
        'user_id' => $owner->id,
        'status' => 'approved',
        'is_approved' => true,
    ]);

    Property::factory()->create([
        'user_id' => $owner->id,
        'status' => 'cancelled',
        'is_approved' => false,
        'submitted_at' => now(),
        'reviewed_at' => now(),
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=draft')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('summary.total', 4)
        ->assertJsonPath('summary.drafts', 1)
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.approved', 1)
        ->assertJsonPath('summary.cancelled', 1)
        ->assertJsonPath('summary.available', 1)
        ->assertJsonPath('summary.rented', 0);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=pending')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('searches admin property records by permanent code, numeric id and owner details', function (): void {
    $owner = User::factory()->owner()->create([
        'full_name' => 'Exact Owner Search',
        'email' => 'owner-property-search@example.test',
        'phone' => '+201001234567',
    ]);
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'title' => 'Distinctive apartment title',
    ]);
    $token = adminPropertyToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=all&search='.$property->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $property->id);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=all&search=owner-property-search%40example.test')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $property->id);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=all&search='.$property->code)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $property->id);
});

it('returns the total student capacity and accurate remaining places in admin lists and details', function (): void {
    $owner = User::factory()->owner()->create();
    $tenant = User::factory()->student()->create();
    $token = adminPropertyToken();
    $property = Property::factory()->student('boys', 4)->create([
        'user_id' => $owner->id,
    ]);

    Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'status' => 'approved',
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

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=all&property_type=student')
        ->assertOk()
        ->assertJsonPath('data.0.capacity', 4)
        ->assertJsonPath('data.0.available_spots', 2);

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.property.capacity', 4)
        ->assertJsonPath('data.property.available_spots', 2);
});

it('rejects invalid admin property filter values instead of silently broadening results', function (): void {
    $token = adminPropertyToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?status=unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?min_price=4000&max_price=1000')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('max_price');

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?from=2026-11-13&to=2026-11-12')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties?governorate=Asyut&city=Nasr%20City')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('city');
});

it('keeps admin property moderation endpoints unavailable to non-admin roles', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create([
        'user_id' => $owner->id,
    ]);
    $token = $owner->createToken('owner-device')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties')
        ->assertForbidden();

    $this->withToken($token)
        ->getJson('/api/v1/admin/properties/'.$property->id)
        ->assertForbidden();
});


it('returns floor, elevator and deposit settings in admin property details', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'monthly_price' => 3000,
        'has_elevator' => false,
        'floor_number' => 4,
        'deposit_enabled' => true,
        'deposit_calculation_type' => 'percentage',
        'deposit_value' => 50,
        'deposit_basis' => 'per_person',
        'deposit_installments' => [
            ['label' => 'At agreement', 'percentage' => 30],
            ['label' => 'At handover', 'percentage' => 70],
        ],
        'deposit_refundable' => true,
        'deposit_terms' => 'Refunded after inspection.',
    ]);

    $this->withToken(adminPropertyToken())
        ->getJson('/api/v1/admin/properties/'.$property->id)
        ->assertOk()
        ->assertJsonPath('data.property.has_elevator', false)
        ->assertJsonPath('data.property.floor_number', 4)
        ->assertJsonPath('data.property.floor_label', 'رابع علوي')
        ->assertJsonPath('data.property.deposit.enabled', true)
        ->assertJsonPath('data.property.deposit.calculation_type', 'percentage')
        ->assertJsonPath('data.property.deposit.amount', 1500)
        ->assertJsonPath('data.property.deposit.installments.0.amount', 450)
        ->assertJsonPath('data.property.deposit.installments.1.amount', 1050)
        ->assertJsonPath('data.property.deposit.refundable', true)
        ->assertJsonPath('data.property.deposit.terms', 'Refunded after inspection.');
});

