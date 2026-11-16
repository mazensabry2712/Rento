<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

function createRentoCompanyForWorkspaceTest($test, string $slug): Company
{
    Auth::forgetGuards();

    $response = $test->withToken($test->platformToken)->postJson('/api/v1/admin/companies', [
        'name' => 'Company '.strtoupper(str_replace('-', ' ', $slug)),
        'slug' => $slug,
        'manager' => [
            'full_name' => 'Company Manager',
            'email' => $slug.'-manager@example.com',
            'password' => 'CompanyManagerPass123',
        ],
    ]);

    $response->assertCreated();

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
        ->createToken('platform-workspace-test', ['*'])
        ->plainTextToken;
});

it('does not promote legacy admin users to platform super admins automatically', function (): void {
    $legacyAdmin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $token = $legacyAdmin->createToken('legacy-admin-token', ['*'])->plainTextToken;

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/companies')
        ->assertForbidden();

    $this->assertDatabaseMissing('platform_memberships', [
        'user_id' => $legacyAdmin->id,
    ]);
});

it('allows the explicitly granted super admin to create a company and manager account', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'north-star-realty');

    $manager = User::query()
        ->where('email', 'north-star-realty-manager@example.com')
        ->firstOrFail();

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'slug' => 'north-star-realty',
        'status' => 'active',
    ]);

    $this->assertDatabaseHas('company_memberships', [
        'company_id' => $company->id,
        'user_id' => $manager->id,
        'status' => 'active',
    ]);

    $this->assertDatabaseHas('platform_memberships', [
        'user_id' => $this->superAdmin->id,
        'status' => 'active',
    ]);

    $registrar = app(PermissionRegistrar::class);
    $previousTeamId = $registrar->getPermissionsTeamId();
    $registrar->setPermissionsTeamId($company->id);

    try {
        expect($manager->hasRole('company_manager'))->toBeTrue();
    } finally {
        $registrar->setPermissionsTeamId($previousTeamId);
    }
});

it('allows a company manager to create staff with permissions they are allowed to delegate', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'blue-house-realty');
    $manager = User::query()
        ->where('email', 'blue-house-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = $manager->createToken('company-manager-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Sales Agent',
            'email' => 'sales-agent@example.com',
            'password' => 'SalesAgentPass123',
            'job_title' => 'Sales Agent',
            'permissions' => ['company.properties.view', 'company.bookings.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'sales-agent@example.com')->firstOrFail();
    $registrar = app(PermissionRegistrar::class);
    $previousTeamId = $registrar->getPermissionsTeamId();
    $registrar->setPermissionsTeamId($company->id);

    try {
        expect($staff->hasRole('company_staff'))->toBeTrue()
            ->and($staff->hasPermissionTo('company.properties.view'))->toBeTrue()
            ->and($staff->hasPermissionTo('company.bookings.view'))->toBeTrue()
            ->and($staff->hasPermissionTo('company.staff.create'))->toBeFalse();
    } finally {
        $registrar->setPermissionsTeamId($previousTeamId);
    }
});

it('prevents staff from delegating a company permission they do not hold', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'limited-delegation-realty');
    $manager = User::query()
        ->where('email', 'limited-delegation-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = $manager->createToken('company-manager-test', ['company-dashboard'])->plainTextToken;

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Assistant Manager',
            'email' => 'assistant-manager@example.com',
            'password' => 'AssistantManager123',
            'permissions' => [
                'company.staff.create',
                'company.staff.permissions.delegate',
                'company.properties.view',
            ],
        ])
        ->assertCreated();

    $assistant = User::query()->where('email', 'assistant-manager@example.com')->firstOrFail();
    $assistantToken = $assistant->createToken('assistant-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();

    $this->withToken($assistantToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Second Agent',
            'email' => 'second-agent@example.com',
            'password' => 'SecondAgentPass123',
            'permissions' => ['company.properties.delete'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');

    $this->assertDatabaseMissing('users', [
        'email' => 'second-agent@example.com',
    ]);
});

it('prevents one company from accessing another company staff list', function (): void {
    $firstCompany = createRentoCompanyForWorkspaceTest($this, 'first-realty');
    $secondCompany = createRentoCompanyForWorkspaceTest($this, 'second-realty');

    $firstManager = User::query()
        ->where('email', 'first-realty-manager@example.com')
        ->firstOrFail();
    $token = $firstManager->createToken('first-company-token', ['company-dashboard'])->plainTextToken;

    expect($firstManager->platformMembership()->exists())->toBeFalse();
    $this->assertDatabaseMissing('company_memberships', [
        'company_id' => $secondCompany->id,
        'user_id' => $firstManager->id,
    ]);

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$secondCompany->slug.'/staff')
        ->assertForbidden();

    $this->assertDatabaseHas('company_memberships', [
        'company_id' => $firstCompany->id,
        'user_id' => $firstManager->id,
        'status' => 'active',
    ]);
});

it('keeps company dashboard accounts out of Flutter login and authenticates them on the company route', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'mobile-isolation-realty');
    $manager = User::query()
        ->where('email', 'mobile-isolation-realty-manager@example.com')
        ->firstOrFail();

    Auth::forgetGuards();

    $this->postJson('/api/v1/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
    ])->assertForbidden()
        ->assertJsonPath('code', 'company_dashboard_only');

    Auth::forgetGuards();

    $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
        'workspace_slug' => $company->slug,
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.workspaces.0.slug', $company->slug);
});

it('rejects a requested workspace the company account does not belong to before creating a token', function (): void {
    createRentoCompanyForWorkspaceTest($this, 'workspace-login-scope');
    $manager = User::query()
        ->where('email', 'workspace-login-scope-manager@example.com')
        ->firstOrFail();

    Auth::forgetGuards();

    $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
        'workspace_slug' => 'different-company-workspace',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.workspace_slug.0', 'بيانات الدخول غير مرتبطة بمساحة العمل المحددة.');

    $this->assertDatabaseMissing('personal_access_tokens', [
        'tokenable_id' => $manager->id,
        'name' => 'rento-company-dashboard',
    ]);
});


it('serves a separate company dashboard shell without requiring an admin web session', function (): void {
    $this->withoutVite();

    $this->get('/company/login')
        ->assertOk()
        ->assertSee('company-app')
        ->assertSee('RENTO | مساحة عمل الشركة');

    $this->get('/company/test-company')
        ->assertOk()
        ->assertSee('company-app');
});

it('exposes only the current member permissions as delegation choices', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'permission-limited-realty');
    $manager = User::query()
        ->where('email', 'permission-limited-realty-manager@example.com')
        ->firstOrFail();
    $managerToken = $manager->createToken('permission-manager-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();
    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'View Only Staff',
            'email' => 'view-only-staff@example.com',
            'password' => 'ViewOnlyStaffPass123',
            'permissions' => ['company.staff.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'view-only-staff@example.com')->firstOrFail();
    $staffToken = $staff->createToken('view-only-staff-test', ['company-dashboard'])->plainTextToken;

    Auth::forgetGuards();
    $response = $this->withToken($staffToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')
        ->assertOk()
        ->assertJsonPath('data.capabilities.staff_view', true)
        ->assertJsonPath('data.capabilities.staff_create', false)
        ->assertJsonPath('data.capabilities.permissions_delegate', false)
        ->assertJsonPath('data.capabilities.staff_suspend', false);

    expect($response->json('data.permissions_catalog'))->toBe(['company.staff.view']);
});
