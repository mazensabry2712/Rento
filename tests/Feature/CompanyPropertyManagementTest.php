<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\User;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

function createRentoPropertyAccessTokenForTest(User $user, string $name): string
{
    $abilities = [
        'company-dashboard',
        ...CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get()
            ->map(fn (CompanyMembership $membership): string => 'company-membership-version:'
                .$membership->id.':'.$membership->access_version)
            ->all(),
    ];

    return $user->createToken($name, $abilities)->plainTextToken;
}

uses(LazilyRefreshDatabase::class);

function rentoCompanyPropertyPayload(array $overrides = []): array
{
    $payload = array_merge([
        'title' => 'Company apartment near campus',
        'monthly_price' => 4200,
        'deposit' => ['amount' => 1800],
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'air_conditioning' => 'normal',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'address_description' => 'Building 8 near the university main gate.',
        'floor_number' => 1,
        'notes' => 'Company managed rental unit.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ], $overrides);

    if ($payload['property_type'] === 'student') {
        unset($payload['air_conditioning']);
    }

    return $payload;
}

function createRentoCompanyForPropertyTest($test, string $slug): Company
{
    Auth::forgetGuards();

    $test->withToken($test->platformToken)
        ->postJson('/api/v1/admin/companies', [
            'name' => 'Company '.strtoupper(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'contact_phone' => '01000000000',
            'manager' => [
                'full_name' => 'Company Manager',
                'email' => $slug.'-manager@example.com',
                'password' => 'CompanyManagerPass123',
            ],
        ])
        ->assertCreated();

    return Company::query()->where('slug', $slug)->firstOrFail();
}

beforeEach(function (): void {
    $this->seed(PermissionCatalogSeeder::class);

    $this->superAdmin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->artisan('rento:grant-super-admin', [
        'email' => $this->superAdmin->email,
    ])->assertExitCode(0);

    $this->superAdmin = $this->superAdmin->fresh();
    $this->platformToken = $this->superAdmin
        ->createToken('company-property-platform-test', ['*'])
        ->plainTextToken;
});

it('allows a company manager to create, list, view and submit a company property', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'company-property-realty');
    $manager = User::query()
        ->where('email', 'company-property-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'company-manager-property-test');

    Auth::forgetGuards();

    $created = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.company.id', $company->id)
        ->assertJsonPath('data.company.slug', $company->slug)
        ->assertJsonPath('data.property.status', 'pending')
        ->assertJsonPath('data.property.air_conditioning', 'normal');

    $propertyId = $created->json('data.property.id');
    $property = Property::query()->findOrFail($propertyId);

    expect($property->company_id)->toBe($company->id)
        ->and($property->user_id)->toBe($manager->id)
        ->and($property->created_by_user_id)->toBe($manager->id);

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/properties')
        ->assertOk()
        ->assertJsonPath('company.id', $company->id)
        ->assertJsonPath('data.0.id', $propertyId);

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId)
        ->assertOk()
        ->assertJsonPath('data.company.id', $company->id)
        ->assertJsonPath('data.property.id', $propertyId)
        ->assertJsonPath('data.property.location_visible', true)
        ->assertJsonPath('data.property.latitude', 27.18096)
        ->assertJsonPath('data.property.longitude', 31.18368);

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId.'/submit')
        ->assertOk()
        ->assertJsonPath('data.property.status', 'pending')
        ->assertJsonPath('data.property.approval_status', 'pending');

    $this->assertDatabaseHas('workspace_audit_logs', [
        'company_id' => $company->id,
        'event' => 'company.property_created',
    ]);

    $this->assertDatabaseHas('workspace_audit_logs', [
        'company_id' => $company->id,
        'event' => 'company.property_submitted',
    ]);

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'company_id' => $company->id,
        'user_id' => $manager->id,
        'created_by_user_id' => $manager->id,
    ]);
});

it('allows a company workspace to create student housing without property-level rent or deposit', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'student-nullable-company');
    $manager = User::query()
        ->where('email', 'student-nullable-company-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'company-student-nullable-test');

    Auth::forgetGuards();

    $response = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload([
            'property_type' => 'student',
            'capacity' => 3,
            'housing_type' => 'girls',
            'monthly_price' => null,
            'deposit' => ['amount' => null],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.monthly_price', null)
        ->assertJsonPath('data.property.deposit.amount', null);

    $this->assertDatabaseHas('properties', [
        'id' => $response->json('data.property.id'),
        'company_id' => $company->id,
        'monthly_price' => null,
        'deposit_amount' => null,
        'deposit_is_offer' => true,
    ]);
});

it('allows a company property manager to select air conditioning for a regular apartment', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'company-air-conditioned-realty');
    $manager = User::query()
        ->where('email', 'company-air-conditioned-realty-manager@example.com')
        ->firstOrFail();
    $token = createRentoPropertyAccessTokenForTest($manager, 'company-air-conditioning-test');

    Auth::forgetGuards();

    $created = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload([
            'air_conditioning' => 'air_conditioned',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.property.air_conditioning', 'air_conditioned');

    $this->assertDatabaseHas('properties', [
        'id' => $created->json('data.property.id'),
        'company_id' => $company->id,
        'air_conditioning' => 'air_conditioned',
    ]);
});

it('allows delegated staff to create company properties', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'delegated-property-realty');
    $manager = User::query()
        ->where('email', 'delegated-property-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'company-manager-staff-test');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Property Staff',
            'email' => 'property-staff@example.com',
            'password' => 'PropertyStaffPass123',
            'permissions' => [
                'company.properties.view',
                'company.properties.create',
            ],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'property-staff@example.com')->firstOrFail();
    $staffToken = createRentoPropertyAccessTokenForTest($staff, 'company-staff-property-test');

    Auth::forgetGuards();

    $created = $this->withToken($staffToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated()
        ->assertJsonPath('data.property.location_visible', true)
        ->assertJsonPath('data.property.latitude', 27.18096);

    $this->assertDatabaseHas('properties', [
        'company_id' => $company->id,
        'created_by_user_id' => $staff->id,
    ]);
});

it('denies staff from creating company properties when create permission is not delegated', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'restricted-property-realty');
    $manager = User::query()
        ->where('email', 'restricted-property-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'company-manager-restricted-test');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Read Only Staff',
            'email' => 'read-only-staff@example.com',
            'password' => 'ReadOnlyStaffPass123',
            'permissions' => ['company.properties.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'read-only-staff@example.com')->firstOrFail();
    $staffToken = createRentoPropertyAccessTokenForTest($staff, 'company-staff-read-only-test');

    Auth::forgetGuards();

    $this->withToken($staffToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertForbidden();

    $this->assertDatabaseMissing('properties', [
        'company_id' => $company->id,
        'created_by_user_id' => $staff->id,
    ]);
});

it('hides company properties from other company workspaces', function (): void {
    $firstCompany = createRentoCompanyForPropertyTest($this, 'first-property-realty');
    $secondCompany = createRentoCompanyForPropertyTest($this, 'second-property-realty');

    $firstManager = User::query()->where('email', 'first-property-realty-manager@example.com')->firstOrFail();
    $secondManager = User::query()->where('email', 'second-property-realty-manager@example.com')->firstOrFail();

    $firstToken = createRentoPropertyAccessTokenForTest($firstManager, 'first-company-property-test');
    $secondToken = createRentoPropertyAccessTokenForTest($secondManager, 'second-company-property-test');

    Auth::forgetGuards();

    $created = $this->withToken($firstToken)
        ->postJson('/api/v1/company/workspaces/'.$firstCompany->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated();

    $propertyId = $created->json('data.property.id');

    Auth::forgetGuards();

    $this->withToken($secondToken)
        ->getJson('/api/v1/company/workspaces/'.$secondCompany->slug.'/properties/'.$propertyId)
        ->assertNotFound();

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'company_id' => $firstCompany->id,
    ]);
});

it('allows a company manager to update a property inside the active workspace', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'company-property-update');
    $manager = User::query()->where('email', 'company-property-update-manager@example.com')->firstOrFail();
    $token = createRentoPropertyAccessTokenForTest($manager, 'company-property-update-test');

    Auth::forgetGuards();
    $created = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated();
    $propertyId = $created->json('data.property.id');

    Auth::forgetGuards();
    $this->withToken($token)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId, [
            'title' => 'Updated company apartment',
            'monthly_price' => 4600,
            'notes' => 'Renovated before listing.',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.title', 'Updated company apartment')
        ->assertJsonPath('data.property.monthly_price', 4600);

    $this->assertDatabaseHas('properties', [
        'id' => $propertyId,
        'company_id' => $company->id,
        'title' => 'Updated company apartment',
        'monthly_price' => 4600,
    ]);
    $this->assertDatabaseHas('workspace_audit_logs', [
        'company_id' => $company->id,
        'event' => 'company.property_updated',
    ]);
});

it('allows company staff with update permission to upload and delete private property photos', function (): void {
    Storage::fake('all_photos');
    $company = createRentoCompanyForPropertyTest($this, 'company-property-photos');
    $manager = User::query()->where('email', 'company-property-photos-manager@example.com')->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'company-property-photos-manager');

    Auth::forgetGuards();
    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Media Editor',
            'email' => 'media-editor@example.com',
            'password' => 'MediaEditorPass123',
            'permissions' => ['company.properties.view', 'company.properties.create', 'company.properties.update'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'media-editor@example.com')->firstOrFail();
    $staffToken = createRentoPropertyAccessTokenForTest($staff, 'company-property-photos-staff');

    Auth::forgetGuards();
    $created = $this->withToken($staffToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated();
    $propertyId = $created->json('data.property.id');

    $files = collect(range(1, 6))
        ->map(fn (int $index) => UploadedFile::fake()->image('room-'.$index.'.jpg', 100, 100))
        ->all();

    Auth::forgetGuards();
    $uploaded = $this->withToken($staffToken)
        ->post('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId.'/photos', [
            'category' => 'bedroom',
            'photos' => $files,
        ])
        ->assertCreated()
        ->assertJsonCount(6, 'data.photos');

    $photoId = $uploaded->json('data.photos.0.id');
    $photo = PropertyPhoto::query()->findOrFail($photoId);
    Storage::disk('all_photos')->assertExists($photo->storage_path);

    Auth::forgetGuards();
    $this->withToken($staffToken)
        ->get(route('api.v1.company.workspaces.properties.photos.show', [
            $company->slug,
            $propertyId,
            $photoId,
        ]))
        ->assertOk();

    Auth::forgetGuards();
    $this->withToken($staffToken)
        ->deleteJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId.'/photos/'.$photoId)
        ->assertOk();

    expect(PropertyPhoto::query()->whereKey($photoId)->exists())->toBeFalse();
    Storage::disk('all_photos')->assertMissing($photo->storage_path);
});

it('allows a company manager to change approved property availability and archive a property', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'company-property-availability');
    $manager = User::query()->where('email', 'company-property-availability-manager@example.com')->firstOrFail();
    $token = createRentoPropertyAccessTokenForTest($manager, 'company-property-availability-test');

    Auth::forgetGuards();
    $created = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated();
    $propertyId = $created->json('data.property.id');
    $property = Property::query()->findOrFail($propertyId);
    $property->forceFill(['status' => 'approved', 'is_approved' => true])->save();

    Auth::forgetGuards();
    $this->withToken($token)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId.'/availability', [
            'availability_status' => 'rented',
        ])
        ->assertOk()
        ->assertJsonPath('data.property.availability_status', 'rented');

    Auth::forgetGuards();
    $this->withToken($token)
        ->deleteJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$propertyId)
        ->assertOk();

    $this->assertSoftDeleted('properties', [
        'id' => $propertyId,
        'company_id' => $company->id,
    ]);
});

it('returns company property action capabilities for staff without staff-list permission', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'property-capability-realty');
    $manager = User::query()
        ->where('email', 'property-capability-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoPropertyAccessTokenForTest($manager, 'property-capability-manager');

    Auth::forgetGuards();
    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Property Viewer',
            'email' => 'property-viewer@example.com',
            'password' => 'PropertyViewerPass123',
            'permissions' => ['company.properties.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'property-viewer@example.com')->firstOrFail();
    $staffToken = createRentoPropertyAccessTokenForTest($staff, 'property-capability-viewer');

    Auth::forgetGuards();
    $this->withToken($staffToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/properties')
        ->assertOk()
        ->assertJsonPath('capabilities.is_platform_super_admin', false)
        ->assertJsonPath('capabilities.properties_create', false)
        ->assertJsonPath('capabilities.properties_update', false)
        ->assertJsonPath('capabilities.properties_delete', false)
        ->assertJsonPath('capabilities.properties_submit', false);
});

it('returns physical room beds and reservation aggregates from the company room list', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'company-room-seat-list');
    $manager = User::query()
        ->where('email', 'company-room-seat-list-manager@example.com')
        ->firstOrFail();
    $token = createRentoPropertyAccessTokenForTest($manager, 'company-room-seat-list-test');

    Auth::forgetGuards();

    $property = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated()
        ->json('data.property');

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$property['id'].'/rooms', [
            'name' => 'Three bed room',
            'monthly_price' => 1250,
            'pricing_unit' => 'bed',
            'beds_count' => 3,
            'whole_room_discount_percent' => 10,
            'has_ac' => true,
            'has_window' => true,
            'has_balcony' => false,
        ])
        ->assertCreated();

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$property['id'].'/rooms')
        ->assertOk()
        ->assertJsonPath('data.rooms.0.beds_count', 3)
        ->assertJsonPath('data.rooms.0.reserved_beds', 0)
        ->assertJsonPath('data.rooms.0.available_beds', 3)
        ->assertJsonPath('data.rooms.0.whole_room.discount_percent', 10)
        ->assertJsonCount(3, 'data.rooms.0.beds')
        ->assertJsonPath('data.rooms.0.beds.0.status', 'available')
        ->assertJsonPath('data.rooms.0.beds.0.is_available', true);
});
