<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

it('redirects guests to the administrator login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('allows an approved administrator to open the dashboard', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('admin-app', false);
});

it('provides dashboard analytics datasets for users properties and bookings', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/admin/data/overview')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'charts' => [
                    'user_roles',
                    'property_types',
                    'booking_statuses',
                    'booking_months',
                ],
            ],
        ]);

    $charts = $response->json('data.charts');
    expect($charts['user_roles'])->toBeArray()
        ->and($charts['property_types'])->toBeArray()
        ->and($charts['booking_statuses'])->toBeArray()
        ->and($charts['booking_months'])->toBeArray();
});

it('does not allow a regular account to use the administrator dashboard', function () {
    $user = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
    ]);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('authenticates administrators through a web session', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
        'email' => 'dashboard-admin@example.test',
        'password' => 'StrongAdminPass123',
    ]);

    $this->postJson('/admin/session', [
        'email' => $admin->email,
        'password' => 'StrongAdminPass123',
        'remember' => true,
    ])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['token']]);

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $admin->id,
        'name' => 'rento-admin-dashboard',
    ]);

    $dashboardToken = $admin->tokens()->where('name', 'rento-admin-dashboard')->latest('id')->firstOrFail();
    expect($dashboardToken->expires_at->toDateString())->toBe(now()->addDays(30)->toDateString());

    $this->getJson('/admin/session/me')
        ->assertOk()
        ->assertJsonPath('data.user.role', 'admin');

    $this->assertAuthenticatedAs($admin, 'web');
});

it('rejects non-administrator credentials on the administrator login', function () {
    $user = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
        'email' => 'tenant@example.test',
        'password' => 'StrongAdminPass123',
    ]);

    $this->postJson('/admin/session', [
        'email' => $user->email,
        'password' => 'StrongAdminPass123',
    ])->assertUnprocessable();

    $this->assertGuest('web');
});


it('renders the administrator sign-in shell with CSRF protection and noindex metadata', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('name="csrf-token"', false)
        ->assertSee('name="robots" content="noindex, nofollow"', false)
        ->assertSee('RENTO | لوحة الإدارة');
});

it('redirects an authenticated approved administrator from login to the dashboard', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->get('/admin/login')
        ->assertRedirect('/admin');
});

it('clears a non-admin web session before rendering the administrator sign-in page', function () {
    $tenant = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
    ]);

    $this->actingAs($tenant)
        ->get('/admin/login')
        ->assertOk()
        ->assertSee('admin-app', false);

    $this->assertGuest('web');
});


it('refreshes an admin dashboard token from an existing approved web session', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->actingAs($admin, 'web')
        ->postJson('/admin/session/token')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['token']]);

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $admin->id,
        'name' => 'rento-admin-dashboard',
    ]);
});

it('does not allow guests to refresh an admin dashboard token', function () {
    $this->postJson('/admin/session/token')
        ->assertUnauthorized();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});
