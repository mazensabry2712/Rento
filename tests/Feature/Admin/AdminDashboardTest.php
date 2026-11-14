<?php

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\CommissionEntry;
use App\Models\Favorite;
use App\Models\Property;
use App\Models\Review;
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

it('includes brokers and verified engagement metrics in the administrator overview', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);
    $student = User::factory()->student()->create();
    User::factory()->create();
    $owner = User::factory()->owner()->create();
    User::factory()->broker()->create();

    $property = Property::factory()->create([
        'user_id' => $owner->id,
        'views_count' => 17,
    ]);

    Favorite::query()->create([
        'user_id' => $student->id,
        'property_id' => $property->id,
    ]);

    $booking = Booking::query()->create([
        'property_id' => $property->id,
        'tenant_id' => $student->id,
        'status' => 'approved',
    ]);

    Review::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'user_id' => $student->id,
        'rating' => 5,
        'comment' => 'A good place.',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/admin/data/overview')
        ->assertOk()
        ->assertJsonPath('data.stats.users', 4)
        ->assertJsonPath('data.stats.property_views', 17)
        ->assertJsonPath('data.stats.favorites', 1)
        ->assertJsonPath('data.stats.pending_reviews', 1);

    $brokerRole = collect($response->json('data.charts.user_roles'))
        ->firstWhere('key', 'broker');

    expect($brokerRole)->not->toBeNull()
        ->and($brokerRole['total'])->toBe(1);
});

it('surfaces operational ageing queues, missing deposit data, seven-day activity and commission records', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();

    $overdueProperty = Property::factory()->create([
        'user_id' => $owner->id,
        'status' => 'pending',
        'is_approved' => false,
        'submitted_at' => now()->subHours(50),
        'deposit_amount' => null,
    ]);

    Property::factory()->create([
        'user_id' => $owner->id,
        'status' => 'approved',
        'is_approved' => true,
        'deposit_amount' => 1250,
    ]);

    $overdueBooking = Booking::query()->create([
        'property_id' => $overdueProperty->id,
        'tenant_id' => $student->id,
        'status' => 'pending',
    ]);
    $overdueBooking->forceFill(['created_at' => now()->subHours(26)])->save();

    CommissionEntry::query()->create(['status' => 'paid', 'net_amount' => 125]);
    CommissionEntry::query()->create(['status' => 'due', 'net_amount' => 200]);
    CommissionEntry::query()->create(['status' => 'estimated', 'net_amount' => 300]);

    $response = $this->actingAs($admin)
        ->getJson('/admin/data/overview')
        ->assertOk()
        ->assertJsonPath('data.stats.overdue_bookings_24h', 1)
        ->assertJsonPath('data.stats.overdue_properties_48h', 1)
        ->assertJsonPath('data.stats.properties_missing_deposit', 1)
        ->assertJsonPath('data.commission_summary.records', 3)
        ->assertJsonPath('data.commission_summary.paid_records', 1)
        ->assertJsonPath('data.commission_summary.due_records', 1)
        ->assertJsonPath('data.commission_summary.estimated_records', 1)
        ->assertJsonPath('data.commission_summary.paid_amount', 125)
        ->assertJsonPath('data.commission_summary.due_amount', 200)
        ->assertJsonPath('data.commission_summary.estimated_amount', 300)
        ->assertJsonPath('data.commission_summary.ledger_ready', false)
        ->assertJsonStructure(['data' => ['charts' => ['daily_activity']]]);

    $dailyActivity = collect($response->json('data.charts.daily_activity'));
    expect($dailyActivity)->toHaveCount(7);

    $today = $dailyActivity->firstWhere('key', now()->toDateString());
    expect($today)->not->toBeNull()
        ->and($today['users'])->toBeGreaterThanOrEqual(2)
        ->and($today['properties'])->toBe(2)
        ->and($dailyActivity->sum('bookings'))->toBe(1);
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

it('revokes administrator dashboard tokens on web logout but preserves unrelated API tokens', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $dashboardToken = $admin->createToken('rento-admin-dashboard');
    $mobileToken = $admin->createToken('mobile-api-client');

    $this->actingAs($admin, 'web')
        ->postJson('/admin/session/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $dashboardToken->accessToken->id,
    ]);

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $mobileToken->accessToken->id,
    ]);

    $this->assertGuest('web');
});
