<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

function createRentoWorkspaceAccessTokenForTest(User $user, string $name): string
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
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'company-manager-test');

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
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'company-manager-test');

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
    $assistantToken = createRentoWorkspaceAccessTokenForTest($assistant, 'assistant-test');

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
    $token = createRentoWorkspaceAccessTokenForTest($firstManager, 'first-company-token');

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
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'permission-manager-test');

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
    $staffToken = createRentoWorkspaceAccessTokenForTest($staff, 'view-only-staff-test');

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


it('updates delegated staff permissions and writes the audit entry in the same operation', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'atomic-permission-update');
    $manager = User::query()
        ->where('email', 'atomic-permission-update-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'atomic-permission-manager');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Permission Update Target',
            'email' => 'permission-update-target@example.com',
            'password' => 'PermissionUpdateTarget123',
            'permissions' => ['company.properties.view', 'company.bookings.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'permission-update-target@example.com')->firstOrFail();
    $membership = CompanyMembership::query()
        ->where('company_id', $company->id)
        ->where('user_id', $staff->id)
        ->firstOrFail();

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/staff/'.$membership->id.'/permissions', [
            'permissions' => ['company.properties.view'],
        ])
        ->assertOk()
        ->assertJsonPath('data.permissions', ['company.properties.view']);

    $directPermissions = app(PermissionTeamContext::class)->runInCompany(
        $company->id,
        fn (): array => $staff->fresh()->getDirectPermissions()->pluck('name')->values()->all(),
        $staff,
    );

    expect($directPermissions)->toBe(['company.properties.view']);

    $audit = \App\Models\WorkspaceAuditLog::query()
        ->where('company_id', $company->id)
        ->where('subject_user_id', $staff->id)
        ->where('event', 'company.staff_permissions_updated')
        ->firstOrFail();

    expect($audit->metadata['permissions'])->toBe(['company.properties.view']);
});

it('prevents a delegated manager from escalating staff permissions through the update endpoint', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'permission-update-ceiling');
    $manager = User::query()
        ->where('email', 'permission-update-ceiling-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'permission-update-ceiling-manager');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Limited Delegating Manager',
            'email' => 'limited-delegating-manager@example.com',
            'password' => 'LimitedDelegatingManager123',
            'permissions' => [
                'company.staff.create',
                'company.staff.permissions.delegate',
                'company.properties.view',
            ],
        ])
        ->assertCreated();

    $assistant = User::query()->where('email', 'limited-delegating-manager@example.com')->firstOrFail();
    $assistantToken = createRentoWorkspaceAccessTokenForTest($assistant, 'limited-delegating-manager-token');

    Auth::forgetGuards();

    $this->withToken($assistantToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Limited Permission Target',
            'email' => 'limited-permission-target@example.com',
            'password' => 'LimitedPermissionTarget123',
            'permissions' => ['company.properties.view'],
        ])
        ->assertCreated();

    $target = User::query()->where('email', 'limited-permission-target@example.com')->firstOrFail();
    $targetMembership = CompanyMembership::query()
        ->where('company_id', $company->id)
        ->where('user_id', $target->id)
        ->firstOrFail();

    Auth::forgetGuards();

    $this->withToken($assistantToken)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/staff/'.$targetMembership->id.'/permissions', [
            'permissions' => ['company.properties.delete'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');

    $directPermissions = app(PermissionTeamContext::class)->runInCompany(
        $company->id,
        fn (): array => $target->fresh()->getDirectPermissions()->pluck('name')->values()->all(),
        $target,
    );

    expect($directPermissions)->toBe(['company.properties.view']);
});


it('allows company managers to read and update allowlisted workspace settings with an audit entry', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'company-settings-realty');
    $manager = User::query()->where('email', 'company-settings-realty-manager@example.com')->firstOrFail();
    $token = createRentoWorkspaceAccessTokenForTest($manager, 'company-settings-manager');
    $endpoint = '/api/v1/company/workspaces/'.$company->slug.'/settings';

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson($endpoint)
        ->assertOk()
        ->assertJsonPath('data.company.slug', $company->slug)
        ->assertJsonPath('capabilities.settings_update', true);

    Auth::forgetGuards();

    $this->withToken($token)
        ->patchJson($endpoint, [
            'name' => 'Updated Company Name',
            'contact_email' => 'office@updated-company.example',
            'contact_phone' => '01012345678',
        ])
        ->assertOk()
        ->assertJsonPath('data.company.name', 'Updated Company Name')
        ->assertJsonPath('data.company.contact_email', 'office@updated-company.example');

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'name' => 'Updated Company Name',
        'contact_email' => 'office@updated-company.example',
        'contact_phone' => '01012345678',
    ]);

    Auth::forgetGuards();

    $this->withToken($token)
        ->patchJson($endpoint, ['name' => '   '])
        ->assertUnprocessable();

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'name' => 'Updated Company Name',
    ]);

    $log = \App\Models\WorkspaceAuditLog::query()
        ->where('company_id', $company->id)
        ->where('event', 'company.settings_updated')
        ->latest('id')
        ->firstOrFail();

    expect($log->metadata['changed_fields'])->toContain('name', 'contact_email', 'contact_phone');
    expect($log->metadata)->not->toHaveKey('contact_phone');
});

it('does not let a settings viewer change company settings', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'company-settings-viewer');
    $manager = User::query()->where('email', 'company-settings-viewer-manager@example.com')->firstOrFail();
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'company-settings-viewer-manager');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Settings Viewer',
            'email' => 'company-settings-viewer@example.com',
            'password' => 'CompanySettingsViewer123',
            'permissions' => ['company.settings.view'],
        ])
        ->assertCreated();

    $viewer = User::query()->where('email', 'company-settings-viewer@example.com')->firstOrFail();
    $viewerToken = createRentoWorkspaceAccessTokenForTest($viewer, 'company-settings-viewer');
    $endpoint = '/api/v1/company/workspaces/'.$company->slug.'/settings';

    Auth::forgetGuards();

    $this->withToken($viewerToken)->getJson($endpoint)->assertOk();

    Auth::forgetGuards();

    $this->withToken($viewerToken)
        ->patchJson($endpoint, ['name' => 'Unauthorized Change'])
        ->assertForbidden();

    $this->assertDatabaseHas('companies', [
        'id' => $company->id,
        'name' => $company->name,
    ]);
});

it('scopes company audit logs to the current workspace and omits private network metadata', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'company-audit-feed');
    $manager = User::query()->where('email', 'company-audit-feed-manager@example.com')->firstOrFail();
    $token = createRentoWorkspaceAccessTokenForTest($manager, 'company-audit-feed-manager');

    \App\Models\WorkspaceAuditLog::query()->create([
        'company_id' => $company->id,
        'actor_user_id' => $manager->id,
        'event' => 'company.staff_created',
        'metadata' => [
            'permissions' => ['company.staff.view'],
            'manager_email' => 'private@example.com',
        ],
        'ip_address' => '203.0.113.55',
        'user_agent' => 'private-test-agent',
        'created_at' => now(),
    ]);

    Auth::forgetGuards();

    $response = $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/audit')
        ->assertOk()
        ->assertJsonPath('data.items.0.event', 'company.staff_created')
        ->assertJsonMissingPath('data.items.0.ip_address')
        ->assertJsonMissingPath('data.items.0.user_agent')
        ->assertJsonMissingPath('data.items.0.metadata.manager_email');

    expect($response->json('data.items.0.metadata.permissions'))->toBe(['company.staff.view']);
});


it('returns only delegated workspace page capabilities for company staff', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'workspace-capability-scope');
    $manager = User::query()
        ->where('email', 'workspace-capability-scope-manager@example.com')
        ->firstOrFail();
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'workspace-capability-manager');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Limited Workspace Staff',
            'email' => 'limited-workspace-staff@example.com',
            'password' => 'LimitedWorkspaceStaff123',
            'permissions' => ['company.staff.view'],
        ])
        ->assertCreated();

    $staff = User::query()
        ->where('email', 'limited-workspace-staff@example.com')
        ->firstOrFail();

    Auth::forgetGuards();

    $login = $this->postJson('/api/v1/company/auth/login', [
        'email' => $staff->email,
        'password' => 'LimitedWorkspaceStaff123',
        'workspace_slug' => $company->slug,
    ]);

    $login->assertOk()
        ->assertJsonPath('data.workspaces.0.capabilities.staff_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.properties_view', false)
        ->assertJsonPath('data.workspaces.0.capabilities.bookings_view', false)
        ->assertJsonPath('data.workspaces.0.capabilities.settings_view', false)
        ->assertJsonPath('data.workspaces.0.capabilities.audit_view', false);

    Auth::forgetGuards();

    $this->withToken($login->json('data.token'))
        ->getJson('/api/v1/company/workspaces')
        ->assertOk()
        ->assertJsonPath('data.workspaces.0.capabilities.staff_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.properties_view', false)
        ->assertJsonPath('data.workspaces.0.capabilities.settings_view', false);

    Auth::forgetGuards();

    $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
        'workspace_slug' => $company->slug,
    ])
        ->assertOk()
        ->assertJsonPath('data.workspaces.0.capabilities.staff_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.properties_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.bookings_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.settings_view', true)
        ->assertJsonPath('data.workspaces.0.capabilities.audit_view', true);
});


it('normalizes company staff names and emails before validation', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'normalized-company-staff');
    $manager = User::query()
        ->where('email', 'normalized-company-staff-manager@example.com')
        ->firstOrFail();
    $token = createRentoWorkspaceAccessTokenForTest($manager, 'normalized-company-staff');
    $endpoint = '/api/v1/company/workspaces/'.$company->slug.'/staff';

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson($endpoint, [
            'full_name' => '   ',
            'email' => 'blank-name@example.com',
            'password' => 'BlankNameCompanyStaff123',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('full_name');

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson($endpoint, [
            'full_name' => 'Normalized Employee',
            'email' => ' Staff.Email@Example.com ',
            'password' => 'NormalizedCompanyStaff123',
        ])
        ->assertCreated();

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson($endpoint, [
            'full_name' => 'Duplicate Employee',
            'email' => 'staff.email@example.com',
            'password' => 'DuplicateCompanyStaff123',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertDatabaseHas('users', [
        'email' => 'staff.email@example.com',
        'full_name' => 'Normalized Employee',
    ]);
});


it('invalidates only the suspended company membership token across reactivation', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'company-token-invalidation');
    $manager = User::query()
        ->where('email', 'company-token-invalidation-manager@example.com')
        ->firstOrFail();

    $secondCompany = createRentoCompanyForWorkspaceTest($this, 'second-token-invalidation-workspace');
    $secondMembership = CompanyMembership::query()->create([
        'company_id' => $secondCompany->id,
        'user_id' => $manager->id,
        'created_by_user_id' => $this->superAdmin->id,
        'job_title' => 'Workspace Staff',
        'status' => 'active',
        'joined_at' => now(),
    ]);

    app(\App\Services\Workspaces\CompanyRoleProvisioner::class)->provision($secondCompany);
    app(\App\Services\Workspaces\PermissionTeamContext::class)->runInCompany(
        $secondCompany->id,
        function () use ($manager): void {
            $manager->assignRole('company_staff');
            $manager->syncPermissions(['company.staff.view']);
        },
        $manager,
    );

    Auth::forgetGuards();

    $login = $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
    ])->assertOk();

    $oldToken = $login->json('data.token');
    $oldAbilities = \Laravel\Sanctum\PersonalAccessToken::findToken($oldToken)->abilities;

    expect($oldAbilities)->toContain('company-membership-version:'.$secondMembership->id.':1');

    Auth::forgetGuards();

    $this->withToken($this->platformToken)
        ->patchJson('/api/v1/admin/companies/'.$company->slug.'/status', ['status' => 'suspended'])
        ->assertOk()
        ->assertJsonPath('data.company.status', 'suspended');

    expect($company->memberships()->firstOrFail()->fresh()->access_version)->toBe(2);

    Auth::forgetGuards();

    $existingTokenCount = \Laravel\Sanctum\PersonalAccessToken::query()
        ->where('tokenable_id', $manager->id)
        ->count();

    $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
        'workspace_slug' => $company->slug,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('workspace_slug');

    expect(\Laravel\Sanctum\PersonalAccessToken::query()
        ->where('tokenable_id', $manager->id)
        ->count())->toBe($existingTokenCount);

    Auth::forgetGuards();

    $this->withToken($this->platformToken)
        ->patchJson('/api/v1/admin/companies/'.$company->slug.'/status', ['status' => 'active'])
        ->assertOk()
        ->assertJsonPath('data.company.status', 'active');

    expect($company->memberships()->firstOrFail()->fresh()->access_version)->toBe(3)
        ->and($secondMembership->fresh()->access_version)->toBe(1);

    Auth::forgetGuards();

    $this->withToken($oldToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')
        ->assertForbidden();

    Auth::forgetGuards();

    // The same token remains valid for another active workspace membership.
    $this->withToken($oldToken)
        ->getJson('/api/v1/company/workspaces/'.$secondCompany->slug.'/staff')
        ->assertOk();

    Auth::forgetGuards();

    $newLogin = $this->postJson('/api/v1/company/auth/login', [
        'email' => $manager->email,
        'password' => 'CompanyManagerPass123',
        'workspace_slug' => $company->slug,
    ])->assertOk();

    $newToken = \Laravel\Sanctum\PersonalAccessToken::findToken($newLogin->json('data.token'));

    expect($newToken)->not->toBeNull()
        ->and($newToken->abilities)->toContain('company-membership-version:'
            .$company->memberships()->where('user_id', $manager->id)->firstOrFail()->id.':3');

    Auth::forgetGuards();

    $this->withToken($newLogin->json('data.token'))
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')
        ->assertOk();
});


it('requires a fresh company dashboard token after staff membership is reactivated', function (): void {
    $company = createRentoCompanyForWorkspaceTest($this, 'company-access-version-check');
    $manager = User::query()->where('email', 'company-access-version-check-manager@example.com')->firstOrFail();
    $managerToken = createRentoWorkspaceAccessTokenForTest($manager, 'manager-access-version-check');
    Auth::forgetGuards();
    $this->withToken($managerToken)->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
        'full_name' => 'Access Version Staff',
        'email' => 'access-version-staff@example.com',
        'password' => 'TestCompanyPassword123',
        'permissions' => ['company.staff.view'],
    ])->assertCreated();
    $staff = User::query()->where('email', 'access-version-staff@example.com')->firstOrFail();
    $membership = CompanyMembership::query()->where('company_id', $company->id)->where('user_id', $staff->id)->firstOrFail();
    $login = $this->postJson('/api/v1/company/auth/login', ['email' => $staff->email, 'password' => 'TestCompanyPassword123', 'workspace_slug' => $company->slug])->assertOk();
    $oldToken = $login->json('data.token');
    Auth::forgetGuards();
    $this->withToken($managerToken)->patchJson('/api/v1/company/workspaces/'.$company->slug.'/staff/'.$membership->id.'/status', ['status' => 'suspended'])->assertOk();
    expect($membership->fresh()->access_version)->toBe(2);
    Auth::forgetGuards();
    $this->withToken($managerToken)->patchJson('/api/v1/company/workspaces/'.$company->slug.'/staff/'.$membership->id.'/status', ['status' => 'active'])->assertOk();
    expect($membership->fresh()->access_version)->toBe(3);
    Auth::forgetGuards();
    $this->withToken($oldToken)->getJson('/api/v1/company/workspaces')->assertOk()->assertJsonCount(0, 'data.workspaces');
    Auth::forgetGuards();
    $this->withToken($oldToken)->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')->assertForbidden();
    Auth::forgetGuards();
    $newLogin = $this->postJson('/api/v1/company/auth/login', ['email' => $staff->email, 'password' => 'TestCompanyPassword123', 'workspace_slug' => $company->slug])->assertOk();
    Auth::forgetGuards();
    $this->withToken($newLogin->json('data.token'))->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')->assertOk();
});
