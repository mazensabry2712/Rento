<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(LazilyRefreshDatabase::class);

function rentoCompanyPropertyPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Company apartment near campus',
        'monthly_price' => 4200,
        'deposit' => ['amount' => 1800],
        'rooms_count' => 3,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'notes' => 'Company managed rental unit.',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
    ], $overrides);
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
    $managerToken = $manager->createToken('company-manager-property-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();

    $created = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.company.id', $company->id)
        ->assertJsonPath('data.company.slug', $company->slug)
        ->assertJsonPath('data.property.status', 'pending');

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
        ->assertJsonPath('data.property.id', $propertyId);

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

it('allows delegated staff to create company properties', function (): void {
    $company = createRentoCompanyForPropertyTest($this, 'delegated-property-realty');
    $manager = User::query()
        ->where('email', 'delegated-property-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = $manager->createToken('company-manager-staff-test', ['company-dashboard'])->plainTextToken;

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
    $staffToken = $staff->createToken('company-staff-property-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();

    $this->withToken($staffToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties', rentoCompanyPropertyPayload())
        ->assertCreated();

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
    $managerToken = $manager->createToken('company-manager-restricted-test', ['company-dashboard'])->plainTextToken;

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
    $staffToken = $staff->createToken('company-staff-read-only-test', ['company-dashboard'])->plainTextToken;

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

    $firstToken = $firstManager->createToken('first-company-property-test', ['company-dashboard'])->plainTextToken;
    $secondToken = $secondManager->createToken('second-company-property-test', ['company-dashboard'])->plainTextToken;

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
