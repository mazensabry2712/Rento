<?php

use App\\Models\\Amenity;
use App\\Models\\Property;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;

uses(RefreshDatabase::class);

function adminAmenitiesManagementToken(): string
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    return $admin->createToken('admin-amenities-management')->plainTextToken;
}

function adminAmenitiesManagementAmenity(array $overrides = []): Amenity
{
    return Amenity::query()->create(array_merge([
        'name_ar' => 'مرفق تجريبي',
        'name_en' => 'Sample amenity',
        'icon' => 'wifi',
        'is_active' => true,
    ], $overrides));
}

it('returns global totals, property usage counts and paginated amenity results', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create(['user_id' => $owner->id]);

    $activeUsed = adminAmenitiesManagementAmenity([
        'name_ar' => 'إنترنت',
        'name_en' => 'Internet',
    ]);
    $inactiveUsed = adminAmenitiesManagementAmenity([
        'name_ar' => 'مصعد',
        'name_en' => 'Elevator',
        'is_active' => false,
    ]);
    $unused = adminAmenitiesManagementAmenity([
        'name_ar' => 'تكييف',
        'name_en' => 'Air conditioning',
    ]);

    $property->amenities()->attach([$activeUsed->id, $inactiveUsed->id]);

    $token = adminAmenitiesManagementToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?status=inactive&usage=used')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('summary.total', 3)
        ->assertJsonPath('summary.active', 2)
        ->assertJsonPath('summary.inactive', 1)
        ->assertJsonPath('summary.used', 2)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $inactiveUsed->id)
        ->assertJsonPath('data.0.properties_count', 1);

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?search=Internet')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $activeUsed->id);

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?search='.$unused->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $unused->id);
});

it('paginates the complete amenity catalog instead of silently stopping at the first page', function (): void {
    foreach (range(1, 26) as $number) {
        adminAmenitiesManagementAmenity([
            'name_ar' => 'مرفق '.$number,
            'name_en' => 'Amenity '.$number,
        ]);
    }

    $this->withToken(adminAmenitiesManagementToken())
        ->getJson('/api/v1/admin/amenities?page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 26)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonCount(1, 'data');
});

it('rejects invalid amenity filters', function (): void {
    $token = adminAmenitiesManagementToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?status=deleted')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?usage=unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('usage');

    $this->withToken($token)
        ->getJson('/api/v1/admin/amenities?search='.str_repeat('a', 256))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('search');
});

it('prevents deleting an amenity linked to a property and preserves its pivot record', function (): void {
    $owner = User::factory()->owner()->create();
    $property = Property::factory()->create(['user_id' => $owner->id]);
    $amenity = adminAmenitiesManagementAmenity();

    $property->amenities()->attach($amenity->id);

    $this->withToken(adminAmenitiesManagementToken())
        ->deleteJson('/api/v1/admin/amenities/'.$amenity->id)
        ->assertConflict()
        ->assertJsonPath('message', 'لا يمكن حذف مرفق مرتبط بعقار. عطّل المرفق بدلًا من حذفه.');

    expect(Amenity::query()->whereKey($amenity->id)->exists())->toBeTrue()
        ->and(DB::table('amenity_property')->where('amenity_id', $amenity->id)->exists())->toBeTrue();
});

it('allows deleting an unused amenity', function (): void {
    $amenity = adminAmenitiesManagementAmenity();

    $this->withToken(adminAmenitiesManagementToken())
        ->deleteJson('/api/v1/admin/amenities/'.$amenity->id)
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Amenity::query()->whereKey($amenity->id)->exists())->toBeFalse();
});

it('keeps the public amenities contract limited to active amenities without admin usage metadata', function (): void {
    $active = adminAmenitiesManagementAmenity(['name_ar' => 'إنترنت']);
    adminAmenitiesManagementAmenity([
        'name_ar' => 'مصعد',
        'is_active' => false,
    ]);

    $this->getJson('/api/v1/amenities')
        ->assertOk()
        ->assertJsonPath('data.0.id', $active->id)
        ->assertJsonMissingPath('data.0.properties_count')
        ->assertJsonCount(1, 'data');
});

it('keeps amenity administration restricted to administrators', function (): void {
    $this->getJson('/api/v1/admin/amenities')->assertUnauthorized();

    $owner = User::factory()->owner()->create([
        'status' => 'approved',
    ]);

    $this->withToken($owner->createToken('non-admin-amenities')->plainTextToken)
        ->getJson('/api/v1/admin/amenities')
        ->assertForbidden();
});
