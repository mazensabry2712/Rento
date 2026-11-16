<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\PlatformMembership;
use App\Models\User;
use App\Models\WorkspaceAuditLog;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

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
    $this->superAdminToken = $this->superAdmin
        ->createToken('platform-staff-management', ['*'])
        ->plainTextToken;
});

function createPlatformStaffForTest($test, string $email, string $roleKey = 'company_viewer'): User
{
    Auth::forgetGuards();

    $test->withToken($test->superAdminToken)
        ->postJson('/api/v1/admin/platform-staff', [
            'full_name' => 'Platform Staff',
            'email' => $email,
            'password' => 'PlatformStaffPass123',
            'role_key' => $roleKey,
        ])
        ->assertCreated();

    return User::query()->where('email', $email)->firstOrFail();
}

function createPlatformApiTokenForTest(User $user, string $name): string
{
    $membership = PlatformMembership::query()
        ->where('user_id', $user->id)
        ->where('status', 'active')
        ->firstOrFail();

    return $user->createToken($name, [
        'platform-dashboard',
        'platform-membership-version:'.$membership->access_version,
    ])->plainTextToken;
}

it('creates a platform staff account with a limited platform role and no company membership', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-viewer@example.com');

    $membership = PlatformMembership::query()
        ->where('user_id', $staff->id)
        ->firstOrFail();

    expect($staff->role)->toBe(UserRole::Business)
        ->and($membership->status)->toBe('active');

    $registrar = app(PermissionRegistrar::class);
    $previousTeamId = $registrar->getPermissionsTeamId();
    $registrar->setPermissionsTeamId(0);

    try {
        expect($staff->hasRole('platform_company_viewer'))->toBeTrue()
            ->and($staff->hasPermissionTo('platform.companies.view'))->toBeTrue()
            ->and($staff->hasPermissionTo('platform.companies.create'))->toBeFalse()
            ->and($staff->hasPermissionTo('platform.permissions.manage'))->toBeFalse();
    } finally {
        $registrar->setPermissionsTeamId($previousTeamId);
    }

    $this->assertDatabaseMissing('company_memberships', ['user_id' => $staff->id]);
});

it('requires the platform dashboard ability even when the user has a platform role', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-ability@example.com');
    $wrongToken = $staff->createToken('unrelated-token', ['some-other-ability'])->plainTextToken;
    $missingVersionToken = $staff->createToken('missing-version-token', ['platform-dashboard'])->plainTextToken;
    $rightToken = createPlatformApiTokenForTest($staff, 'platform-dashboard-token');

    Auth::forgetGuards();

    $this->withToken($wrongToken)
        ->getJson('/api/v1/admin/companies')
        ->assertForbidden();

    Auth::forgetGuards();

    $this->withToken($missingVersionToken)
        ->getJson('/api/v1/admin/companies')
        ->assertForbidden();

    Auth::forgetGuards();

    $this->withToken($rightToken)
        ->getJson('/api/v1/admin/companies')
        ->assertOk();
});

it('allows a platform viewer to list companies but denies company creation and platform staff management', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-viewer-api@example.com');
    $token = createPlatformApiTokenForTest($staff, 'platform-viewer-api');

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/companies')
        ->assertOk()
        ->assertJsonPath('capabilities.companies_create', false)
        ->assertJsonPath('capabilities.companies_suspend', false);

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/admin/companies', [
            'name' => 'Unauthorized Company',
            'slug' => 'unauthorized-company',
            'manager' => [
                'full_name' => 'Manager',
                'email' => 'unauthorized-manager@example.com',
                'password' => 'UnauthorizedManager123',
            ],
        ])
        ->assertForbidden();

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/admin/platform-staff', [
            'full_name' => 'Escalation Attempt',
            'email' => 'escalation-attempt@example.com',
            'password' => 'EscalationAttempt123',
            'role_key' => 'company_operator',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'escalation-attempt@example.com']);
});

it('allows platform operators to create companies without granting them staff-management permission', function (): void {
    $operator = createPlatformStaffForTest($this, 'platform-operator@example.com', 'company_operator');
    $token = createPlatformApiTokenForTest($operator, 'platform-operator-api');

    Auth::forgetGuards();

    $response = $this->withToken($token)
        ->postJson('/api/v1/admin/companies', [
            'name' => 'Operator Managed Realty',
            'slug' => 'operator-managed-realty',
            'manager' => [
                'full_name' => 'Company Manager',
                'email' => 'operator-company-manager@example.com',
                'password' => 'OperatorCompanyManager123',
            ],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.company.slug', 'operator-managed-realty');

    $this->assertDatabaseHas('companies', ['slug' => 'operator-managed-realty']);

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/platform-staff')
        ->assertForbidden();
});

it('allows a platform auditor to read sanitized central audit logs only', function (): void {
    $auditor = createPlatformStaffForTest($this, 'platform-auditor@example.com', 'auditor');
    $token = createPlatformApiTokenForTest($auditor, 'platform-auditor-api');

    WorkspaceAuditLog::query()->create([
        'company_id' => null,
        'actor_user_id' => $this->superAdmin->id,
        'subject_user_id' => $auditor->id,
        'event' => 'platform.staff_created',
        'metadata' => [
            'role_key' => 'auditor',
            'manager_email' => 'private@example.com',
        ],
        'ip_address' => '203.0.113.20',
        'user_agent' => 'private-user-agent',
        'created_at' => now(),
    ]);

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/platform-audit')
        ->assertOk()
        ->assertJsonPath('data.items.0.event', 'platform.staff_created')
        ->assertJsonPath('data.items.0.metadata.role_key', 'auditor')
        ->assertJsonMissingPath('data.items.0.metadata.manager_email')
        ->assertJsonMissingPath('data.items.0.ip_address')
        ->assertJsonMissingPath('data.items.0.user_agent');

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/companies')
        ->assertOk();
});

it('keeps platform staff accounts out of mobile authentication and does not issue mobile tokens', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-mobile-denied@example.com');

    $this->postJson('/api/v1/auth/login', [
        'email' => $staff->email,
        'password' => 'PlatformStaffPass123',
        'device_name' => 'rento-mobile',
    ])
        ->assertForbidden()
        ->assertJsonPath('code', 'company_dashboard_only');

    $this->assertDatabaseMissing('personal_access_tokens', [
        'tokenable_id' => $staff->id,
        'name' => 'rento-mobile',
    ]);
});

it('authenticates platform staff with a scoped token into their workspace and denies ordinary admin pages', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-login@example.com');

    $response = $this->postJson('/admin/session', [
        'email' => $staff->email,
        'password' => 'PlatformStaffPass123',
    ])
        ->assertOk()
        ->assertJsonPath('data.redirect_to', '/admin/companies');

    $this->assertAuthenticatedAs($staff, 'web');

    $token = PersonalAccessToken::findToken($response->json('data.token'));
    $membership = PlatformMembership::query()->where('user_id', $staff->id)->firstOrFail();

    expect($token)->not->toBeNull()
        ->and($token->abilities)->toBe([
            'platform-dashboard',
            'platform-membership-version:'.$membership->access_version,
        ]);

    $this->get('/admin/companies')->assertOk();
    $this->get('/admin/users')->assertForbidden();
    $this->getJson('/admin/session/me')
        ->assertOk()
        ->assertJsonPath('data.user.role', 'business')
        ->assertJsonPath('data.user.can_access_platform', true)
        ->assertJsonPath('data.user.can_manage_platform_staff', false);
});

it('revokes old platform tokens and web sessions permanently across suspension and reactivation', function (): void {
    $staff = createPlatformStaffForTest($this, 'platform-suspended@example.com');
    $membership = PlatformMembership::query()->where('user_id', $staff->id)->firstOrFail();
    $staleToken = createPlatformApiTokenForTest($staff, 'platform-stale-token');

    $login = $this->postJson('/admin/session', [
        'email' => $staff->email,
        'password' => 'PlatformStaffPass123',
    ])->assertOk();

    $oldDashboardToken = PersonalAccessToken::findToken($login->json('data.token'));
    expect($oldDashboardToken)->not->toBeNull();

    $this->assertAuthenticatedAs($staff, 'web');

    // Sanctum checks configured guards (including "web") before looking at
    // the bearer token. Temporarily remove those guards for these API calls so
    // the explicit Super Admin/stale tokens are the identities being tested,
    // while preserving the staff browser session for the revocation checks.
    $withBearerToken = function (string $token, callable $callback): void {
        $originalSanctumGuards = config('sanctum.guard', ['web']);

        config(['sanctum.guard' => []]);
        Auth::forgetGuards();

        try {
            $callback($token);
        } finally {
            config(['sanctum.guard' => $originalSanctumGuards]);
            Auth::forgetGuards();
        }
    };

    $withBearerToken($this->superAdminToken, function (string $token) use ($membership): void {
        $this->withToken($token)
            ->patchJson('/api/v1/admin/platform-staff/'.$membership->id.'/status', [
                'status' => 'suspended',
            ])
            ->assertOk();
    });

    expect($membership->fresh()->access_version)->toBe(2);

    $withBearerToken($this->superAdminToken, function (string $token) use ($membership): void {
        $this->withToken($token)
            ->patchJson('/api/v1/admin/platform-staff/'.$membership->id.'/status', [
                'status' => 'active',
            ])
            ->assertOk();
    });

    expect($membership->fresh()->access_version)->toBe(3);

    $withBearerToken($staleToken, function (string $token): void {
        $this->withToken($token)
            ->getJson('/api/v1/admin/companies')
            ->assertForbidden();
    });

    Auth::forgetGuards();

    $this->get('/admin/companies')->assertRedirect('/admin/login');
    $this->assertGuest('web');

    $this->postJson('/admin/session', [
        'email' => $staff->email,
        'password' => 'PlatformStaffPass123',
    ])->assertOk();

    $this->get('/admin/companies')->assertOk();

    $this->assertDatabaseHas('platform_memberships', [
        'id' => $membership->id,
        'status' => 'active',
        'revoked_by_user_id' => null,
        'access_version' => 3,
    ]);

    expect($oldDashboardToken->fresh())->toBeNull();
});



it('normalizes platform staff names and emails before validation', function (): void {
    createPlatformStaffForTest($this, 'normalized-platform-staff@example.com');

    Auth::forgetGuards();

    $this->withToken($this->superAdminToken)
        ->postJson('/api/v1/admin/platform-staff', [
            'full_name' => '   ',
            'email' => 'blank-platform-name@example.com',
            'password' => 'BlankPlatformStaff123',
            'role_key' => 'company_viewer',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('full_name');

    Auth::forgetGuards();

    $this->withToken($this->superAdminToken)
        ->postJson('/api/v1/admin/platform-staff', [
            'full_name' => 'Duplicate Platform Staff',
            'email' => ' NORMALIZED-PLATFORM-STAFF@EXAMPLE.COM ',
            'password' => 'DuplicatePlatformStaff123',
            'role_key' => 'company_viewer',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});


it('does not expose internal company settings to platform staff company listings or status updates', function (): void {
    $auditor = createPlatformStaffForTest($this, 'platform-company-settings-auditor@example.com', 'company_viewer');
    $company = Company::query()->create([
        'name' => 'Private Settings Realty',
        'slug' => 'private-settings-realty',
        'contact_email' => 'office@private-settings.example',
        'contact_phone' => '01012345678',
        'status' => 'active',
        'settings' => [
            'billing_secret' => 'must-not-leak',
            'internal_notes' => 'sensitive company-only notes',
        ],
    ]);
    $token = createPlatformApiTokenForTest($auditor, 'company-settings-auditor');

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/companies')
        ->assertOk()
        ->assertJsonPath('data.data.0.slug', 'private-settings-realty')
        ->assertJsonPath('data.data.0.memberships_count', 0)
        ->assertJsonMissingPath('data.data.0.settings')
        ->assertDontSee('must-not-leak')
        ->assertDontSee('sensitive company-only notes');

    Auth::forgetGuards();

    $this->withToken($this->superAdminToken)
        ->patchJson('/api/v1/admin/companies/'.$company->slug.'/status', [
            'status' => 'suspended',
        ])
        ->assertOk()
        ->assertJsonPath('data.company.status', 'suspended')
        ->assertJsonMissingPath('data.company.settings')
        ->assertDontSee('must-not-leak')
        ->assertDontSee('sensitive company-only notes');
});


it('normalizes company and manager details before platform company creation validation', function (): void {
    $operator = createPlatformStaffForTest($this, 'platform-normalized-company-operator@example.com', 'company_operator');
    $token = createPlatformApiTokenForTest($operator, 'platform-normalized-company');

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/admin/companies', [
            'name' => '   ',
            'slug' => 'blank-company-name',
            'manager' => [
                'full_name' => 'Valid Manager',
                'email' => 'blank-company-name-manager@example.com',
                'password' => 'BlankCompanyManager123',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    Auth::forgetGuards();

    $created = $this->withToken($token)
        ->postJson('/api/v1/admin/companies', [
            'name' => '  Normalized Realty  ',
            'slug' => ' Normalized-Realty ',
            'contact_email' => ' OFFICE@NORMALIZED-REALTY.EXAMPLE ',
            'contact_phone' => '   ',
            'manager' => [
                'full_name' => '  Normalized Manager  ',
                'email' => ' NORMALIZED.MANAGER@EXAMPLE.COM ',
                'password' => 'NormalizedManagerPass123',
                'phone' => '   ',
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.company.name', 'Normalized Realty')
        ->assertJsonPath('data.company.slug', 'normalized-realty')
        ->assertJsonPath('data.company.contact_email', 'office@normalized-realty.example')
        ->assertJsonPath('data.company.contact_phone', null)
        ->assertJsonPath('data.manager.full_name', 'Normalized Manager')
        ->assertJsonPath('data.manager.email', 'normalized.manager@example.com');

    $company = Company::query()->where('slug', 'normalized-realty')->firstOrFail();
    expect($company->contact_phone)->toBeNull();

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/admin/companies', [
            'name' => 'Another Realty',
            'slug' => 'another-normalized-realty',
            'manager' => [
                'full_name' => 'Duplicate Manager',
                'email' => 'normalized.manager@example.com',
                'password' => 'AnotherManagerPass123',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('manager.email');
});
