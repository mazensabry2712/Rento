<?php

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Property;
use App\Models\Rental;
use App\Models\User;
use App\Services\Workspaces\PermissionTeamContext;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function createRentoBookingAccessTokenForTest(User $user, string $name): string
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

function createRentoBookingCompany($test, string $slug): array
{
    Auth::forgetGuards();

    $test->withToken($test->platformToken)
        ->postJson('/api/v1/admin/companies', [
            'name' => 'Company '.strtoupper(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'manager' => [
                'full_name' => 'Booking Manager',
                'email' => $slug.'-manager@example.com',
                'password' => 'BookingManagerPass123',
            ],
        ])
        ->assertCreated();

    $company = Company::query()->where('slug', $slug)->firstOrFail();
    $manager = User::query()->where('email', $slug.'-manager@example.com')->firstOrFail();

    return [$company, $manager];
}

function createRentoCompanyBookingProperty(Company $company, User $manager, int $capacity = 2): Property
{
    $property = $manager->properties()->create([
        'title' => 'Company managed apartment',
        'monthly_price' => 4000,
        'deposit_amount' => 1000,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => $capacity > 0 ? 'student' : 'tenant',
        'district' => 'Asyut',
        'governorate' => 'Asyut',
        'city' => 'Assuit',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'capacity' => $capacity > 0 ? $capacity : null,
        'housing_type' => $capacity > 0 ? 'boys' : null,
        'status' => 'approved',
        'is_approved' => true,
        'availability_status' => 'available',
    ]);

    $property->forceFill([
        'company_id' => $company->id,
        'created_by_user_id' => $manager->id,
    ])->save();

    return $property;
}

function createRentoPendingBooking(Property $property, User $tenant): Booking
{
    return $property->bookings()->create([
        'tenant_id' => $tenant->id,
        'status' => 'pending',
        'notes' => 'Please contact me.',
        'deposit_snapshot' => ['amount' => 1000],
    ]);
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
        ->createToken('company-booking-platform-test', ['*'])
        ->plainTextToken;
});

it('lists and isolates booking requests within the active company workspace', function (): void {
    [$firstCompany, $firstManager] = createRentoBookingCompany($this, 'first-booking-realty');
    [$secondCompany, $secondManager] = createRentoBookingCompany($this, 'second-booking-realty');

    $firstProperty = createRentoCompanyBookingProperty($firstCompany, $firstManager);
    $secondProperty = createRentoCompanyBookingProperty($secondCompany, $secondManager);

    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);
    $firstBooking = createRentoPendingBooking($firstProperty, $tenant);
    $secondBooking = createRentoPendingBooking($secondProperty, $tenant);

    $token = createRentoBookingAccessTokenForTest($firstManager, 'company-booking-list-test');

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$firstCompany->slug.'/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.id', $firstBooking->id)
        ->assertJsonMissing(['id' => $secondBooking->id]);

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$firstCompany->slug.'/bookings/'.$secondBooking->id)
        ->assertNotFound();
});

it('allows a company manager with booking permission to approve a pending booking once', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'approve-booking-realty');

    $property = createRentoCompanyBookingProperty($company, $manager, 1);
    $tenant = User::factory()->student()->create(['gender' => 'male', 'status' => 'approved']);
    $booking = createRentoPendingBooking($property, $tenant);
    $token = createRentoBookingAccessTokenForTest($manager, 'company-booking-approve-test');

    Auth::forgetGuards();

    $this->withToken($token)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/bookings/'.$booking->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.booking.status', 'approved');

    expect($booking->fresh()->status)->toBe('approved')
        ->and($property->fresh()->availability_status)->toBe('rented');

    Auth::forgetGuards();

    $this->withToken($token)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/bookings/'.$booking->id.'/approve')
        ->assertStatus(409);
});

it('does not allow booking response when the staff permission is missing', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'limited-booking-realty');

    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);
    $booking = createRentoPendingBooking($property, $tenant);

    $managerToken = createRentoBookingAccessTokenForTest($manager, 'company-booking-staff-setup');
    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Read Only Staff',
            'email' => 'booking-read-only@example.com',
            'password' => 'ReadOnlyBooking123',
            'permissions' => ['company.bookings.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'booking-read-only@example.com')->firstOrFail();
    $staffToken = createRentoBookingAccessTokenForTest($staff, 'company-booking-read-only');

    Auth::forgetGuards();

    $this->withToken($staffToken)
        ->patchJson('/api/v1/company/workspaces/'.$company->slug.'/bookings/'.$booking->id.'/approve')
        ->assertForbidden();

    expect($booking->fresh()->status)->toBe('pending');
});

it('returns booking response capability without requiring staff-list access', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'booking-capability-realty');
    $property = createRentoCompanyBookingProperty($company, $manager);
    $managerToken = createRentoBookingAccessTokenForTest($manager, 'booking-capability-manager');

    Auth::forgetGuards();
    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Booking Viewer',
            'email' => 'booking-viewer@example.com',
            'password' => 'BookingViewerPass123',
            'permissions' => ['company.bookings.view'],
        ])
        ->assertCreated();

    $staff = User::query()->where('email', 'booking-viewer@example.com')->firstOrFail();
    $staffToken = createRentoBookingAccessTokenForTest($staff, 'booking-capability-viewer');

    Auth::forgetGuards();
    $this->withToken($staffToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/bookings')
        ->assertOk()
        ->assertJsonPath('capabilities.is_platform_super_admin', false)
        ->assertJsonPath('capabilities.bookings_respond', false);
});

it('protects tenant phone numbers in company bookings with a dedicated permission', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'private-booking-contact-realty');

    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
        'phone' => '01012345678',
    ]);
    $booking = createRentoPendingBooking($property, $tenant);
    $managerToken = createRentoBookingAccessTokenForTest($manager, 'private-booking-contact-manager');
    $endpoint = '/api/v1/company/workspaces/'.$company->slug.'/bookings';

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->getJson($endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.id', $booking->id)
        ->assertJsonPath('data.0.tenant.phone', '01012345678')
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', true);

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Booking Read Only',
            'email' => 'private-booking-read-only@example.com',
            'password' => 'PrivateBookingReadOnly123',
            'permissions' => ['company.bookings.view'],
        ])
        ->assertCreated();

    $readOnly = User::query()->where('email', 'private-booking-read-only@example.com')->firstOrFail();
    $readOnlyToken = createRentoBookingAccessTokenForTest($readOnly, 'private-booking-read-only');

    Auth::forgetGuards();

    $this->withToken($readOnlyToken)
        ->getJson($endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.tenant.phone', null)
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', false);

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Booking Contact Staff',
            'email' => 'private-booking-contact@example.com',
            'password' => 'PrivateBookingContact123',
            'permissions' => [
                'company.bookings.view',
                'company.bookings.view_tenant_contact',
            ],
        ])
        ->assertCreated();

    $contactStaff = User::query()->where('email', 'private-booking-contact@example.com')->firstOrFail();
    $contactToken = createRentoBookingAccessTokenForTest($contactStaff, 'private-booking-contact');

    Auth::forgetGuards();

    $this->withToken($contactToken)
        ->getJson($endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.tenant.phone', '01012345678')
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', true);
});

it('requires the explicit tenant contact permission even for the company manager role', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'manager-contact-revocation');
    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
        'phone' => '01098765432',
    ]);
    createRentoPendingBooking($property, $tenant);
    $token = createRentoBookingAccessTokenForTest($manager, 'manager-contact-revocation');

    app(PermissionTeamContext::class)->runInCompany($company->id, function () use ($company): void {
        $managerRole = Role::query()
            ->where('name', 'company_manager')
            ->where('company_id', $company->id)
            ->firstOrFail();

        $managerRole->revokePermissionTo('company.bookings.view_tenant_contact');
    }, $manager);

    Auth::forgetGuards();

    $staffResponse = $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/staff')
        ->assertOk();

    expect($staffResponse->json('data.permissions_catalog'))
        ->not->toContain('company.bookings.view_tenant_contact');

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Contact Permission Escalation',
            'email' => 'manager-contact-escalation@example.com',
            'password' => 'ManagerContactEscalation123',
            'permissions' => ['company.bookings.view', 'company.bookings.view_tenant_contact'],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.permissions.0', 'لا يمكنك تفويض صلاحية غير ممنوحة لك.');

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.tenant.phone', null)
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', false);
});

it('backfills tenant contact permission for existing company manager roles', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'legacy-manager-contact-backfill');
    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
        'phone' => '01011223344',
    ]);
    createRentoPendingBooking($property, $tenant);
    $token = createRentoBookingAccessTokenForTest($manager, 'legacy-manager-contact-backfill');

    app(PermissionTeamContext::class)->runInCompany($company->id, function () use ($company): void {
        Role::query()
            ->where('name', 'company_manager')
            ->where('company_id', $company->id)
            ->firstOrFail()
            ->revokePermissionTo('company.bookings.view_tenant_contact');
    }, $manager);

    $migration = require database_path(
        'migrations/2026_11_16_120001_backfill_company_booking_contact_permission.php',
    );
    $migration->up();

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.tenant.phone', '01011223344')
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', true);
});

it('rolls back only tenant contact grants introduced by the manager backfill', function (): void {
    // The test executes a migration down() that drops a table. MySQL DDL commits
    // implicitly and would escape the enclosing RefreshDatabase transaction.
    // The rollback behavior is exercised here on transactional SQLite; MySQL
    // rollback is verified separately on a disposable database in DOC/32.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The migration DDL rollback regression runs on transactional SQLite only.');
    }

    [$preGrantedCompany, $preGrantedManager] = createRentoBookingCompany($this, 'pre-granted-contact-company');
    [$backfillCompany, $backfillManager] = createRentoBookingCompany($this, 'backfilled-contact-company');

    app(PermissionTeamContext::class)->runInCompany($backfillCompany->id, function () use ($backfillCompany): void {
        Role::query()
            ->where('name', 'company_manager')
            ->where('company_id', $backfillCompany->id)
            ->firstOrFail()
            ->revokePermissionTo('company.bookings.view_tenant_contact');
    }, $backfillManager);

    $migration = require database_path(
        'migrations/2026_11_16_120001_backfill_company_booking_contact_permission.php',
    );

    $migration->up();
    $migration->down();

    $preGrantedPermissionRemains = app(PermissionTeamContext::class)->runInCompany(
        $preGrantedCompany->id,
        fn (): bool => Role::query()
            ->where('name', 'company_manager')
            ->where('company_id', $preGrantedCompany->id)
            ->firstOrFail()
            ->hasPermissionTo('company.bookings.view_tenant_contact'),
        $preGrantedManager,
    );

    $backfilledPermissionWasRemoved = app(PermissionTeamContext::class)->runInCompany(
        $backfillCompany->id,
        fn (): bool => Role::query()
            ->where('name', 'company_manager')
            ->where('company_id', $backfillCompany->id)
            ->firstOrFail()
            ->hasPermissionTo('company.bookings.view_tenant_contact'),
        $backfillManager,
    );

    expect($preGrantedPermissionRemains)->toBeTrue()
        ->and($backfilledPermissionWasRemoved)->toBeFalse();
});

it('retains central super admin tenant contact access inside a company workspace', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'central-admin-booking-access');
    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create([
        'role' => UserRole::Tenant,
        'status' => 'approved',
        'phone' => '01055667788',
    ]);
    createRentoPendingBooking($property, $tenant);

    Auth::forgetGuards();

    $this->withToken($this->platformToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/bookings')
        ->assertOk()
        ->assertJsonPath('data.0.tenant.phone', '01055667788')
        ->assertJsonPath('capabilities.is_platform_super_admin', true)
        ->assertJsonPath('capabilities.bookings_view_tenant_contact', true);
});


it('allows authorized company booking staff to create a tenant-confirmed rental proposal', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'rental-proposal-realty');

    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);
    $booking = createRentoPendingBooking($property, $tenant);
    $booking->forceFill(['status' => 'approved'])->save();

    $token = createRentoBookingAccessTokenForTest($manager, 'company-rental-proposal-test');
    Auth::forgetGuards();

    $response = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/bookings/'.$booking->id.'/rental', [
            'starts_on' => now()->addDays(4)->toDateString(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.rental.status', 'pending_confirmation')
        ->assertJsonPath('data.rental.tenant.id', $tenant->id);

    $rentalId = $response->json('data.rental.id');

    $this->assertDatabaseHas('rentals', [
        'id' => $rentalId,
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $manager->id,
        'status' => 'pending_confirmation',
    ]);
});


it('requires the renter rather than a second company staff member to confirm a company handover', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'rental-handover-workspace');

    $property = createRentoCompanyBookingProperty($company, $manager);
    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);
    $booking = createRentoPendingBooking($property, $tenant);
    $booking->forceFill(['status' => 'approved'])->save();

    $rental = Rental::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $manager->id,
        'status' => 'confirmed',
        'starts_on' => now()->toDateString(),
        'rent_snapshot' => $booking->rent_snapshot ?? [
            'amount' => 4000,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 4000,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => $booking->deposit_snapshot,
    ]);

    $token = createRentoBookingAccessTokenForTest($manager, 'company-rental-handover-test');
    $payload = [
        'checklist' => [
            'cleanliness' => 'clean',
            'keys_handed_over' => true,
            'furniture_present' => true,
            'appliances_working' => true,
        ],
    ];

    Auth::forgetGuards();

    $response = $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/rentals/'.$rental->id.'/handovers/check-in', $payload)
        ->assertCreated()
        ->assertJsonPath('data.handover.status', 'pending_confirmation');

    $handoverId = $response->json('data.handover.id');

    Auth::forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/rentals/'.$rental->id.'/handovers/'.$handoverId.'/confirm')
        ->assertStatus(409);

    Auth::forgetGuards();

    $this->withToken(createRentoBookingAccessTokenForTest($tenant, 'company-rental-handover-tenant'))
        ->postJson('/api/v1/rentals/'.$rental->id.'/handovers/'.$handoverId.'/confirm')
        ->assertOk();

    expect($rental->fresh()->status)->toBe('active');
});


it('keeps viewing slots and appointment decisions inside the company workspace permissions', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'company-viewing-realty');
    $property = createRentoCompanyBookingProperty($company, $manager, 0);
    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);
    $managerToken = createRentoBookingAccessTokenForTest($manager, 'company-viewing-manager');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/staff', [
            'full_name' => 'Viewing Read Only',
            'email' => 'company-viewing-read-only@example.com',
            'password' => 'CompanyViewingReadOnly123',
            'permissions' => ['company.bookings.view'],
        ])
        ->assertCreated();

    $viewer = User::query()->where('email', 'company-viewing-read-only@example.com')->firstOrFail();
    $viewerToken = createRentoBookingAccessTokenForTest($viewer, 'company-viewing-viewer');

    Auth::forgetGuards();

    $this->withToken($viewerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$property->id.'/viewing-slots', [
            'starts_at' => now()->addDays(5)->setTime(12, 0)->toIso8601String(),
            'ends_at' => now()->addDays(5)->setTime(12, 30)->toIso8601String(),
        ])
        ->assertForbidden();

    Auth::forgetGuards();

    $slotResponse = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/properties/'.$property->id.'/viewing-slots', [
            'starts_at' => now()->addDays(5)->setTime(12, 0)->toIso8601String(),
            'ends_at' => now()->addDays(5)->setTime(12, 30)->toIso8601String(),
        ])
        ->assertCreated();

    $slotId = $slotResponse->json('data.slot.id');

    Auth::forgetGuards();

    $appointmentResponse = $this->withToken(createRentoBookingAccessTokenForTest($tenant, 'company-viewing-tenant'))
        ->postJson('/api/v1/viewing-slots/'.$slotId.'/appointments')
        ->assertCreated();

    $appointmentId = $appointmentResponse->json('data.appointment.id');

    Auth::forgetGuards();

    $this->withToken($viewerToken)
        ->getJson('/api/v1/company/workspaces/'.$company->slug.'/viewing-appointments')
        ->assertOk()
        ->assertJsonPath('data.0.id', $appointmentId)
        ->assertJsonMissingPath('data.0.requester.phone');

    Auth::forgetGuards();

    $this->withToken($viewerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/viewing-appointments/'.$appointmentId.'/approve')
        ->assertForbidden();

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/viewing-appointments/'.$appointmentId.'/approve')
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'confirmed');
});


it('allows authorized company staff to request mutual rental cancellation and propose an extension', function (): void {
    [$company, $manager] = createRentoBookingCompany($this, 'company-rental-amendments');
    $property = createRentoCompanyBookingProperty($company, $manager, 2);
    $tenant = User::factory()->create(['role' => UserRole::Tenant, 'status' => 'approved']);

    $booking = createRentoPendingBooking($property, $tenant);
    $booking->forceFill(['status' => 'approved'])->save();

    $confirmedRental = Rental::query()->create([
        'booking_id' => $booking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $manager->id,
        'status' => 'confirmed',
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(20)->toDateString(),
        'rent_snapshot' => $booking->rent_snapshot ?? [
            'amount' => 4000,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 4000,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => $booking->deposit_snapshot,
    ]);

    $activeBooking = createRentoPendingBooking($property, $tenant);
    $activeBooking->forceFill(['status' => 'approved'])->save();
    $activeRental = Rental::query()->create([
        'booking_id' => $activeBooking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $manager->id,
        'status' => 'active',
        'starts_on' => now()->subDays(10)->toDateString(),
        'ends_on' => now()->addDays(10)->toDateString(),
        'checked_in_at' => now()->subDays(10),
        'rent_snapshot' => $activeBooking->rent_snapshot ?? [
            'amount' => 4000,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 4000,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => $activeBooking->deposit_snapshot,
    ]);

    $managerToken = createRentoBookingAccessTokenForTest($manager, 'company-rental-amendments');

    Auth::forgetGuards();

    $cancellation = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/rentals/'.$confirmedRental->id.'/cancellation-requests', [
            'reason' => 'The company can no longer provide this confirmed unit.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.cancellation_request.status', 'pending');

    $cancellationId = $cancellation->json('data.cancellation_request.id');

    Auth::forgetGuards();

    $this->withToken(createRentoBookingAccessTokenForTest($tenant, 'company-rental-cancellation-tenant'))
        ->postJson('/api/v1/rentals/'.$confirmedRental->id.'/cancellation-requests/'.$cancellationId.'/accept')
        ->assertOk()
        ->assertJsonPath('data.cancellation_request.status', 'accepted');

    expect($confirmedRental->fresh()->status)->toBe('cancelled')
        ->and($confirmedRental->booking()->firstOrFail()->occupancy_released_at)->not->toBeNull();

    Auth::forgetGuards();

    $renewal = $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/rentals/'.$activeRental->id.'/renewal-requests', [
            'new_ends_on' => now()->addDays(45)->toDateString(),
            'notes' => 'Continue the current stay.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.renewal_request.status', 'pending');

    $renewalId = $renewal->json('data.renewal_request.id');
    $newEndDate = $renewal->json('data.renewal_request.proposed_ends_on');

    Auth::forgetGuards();

    $this->withToken(createRentoBookingAccessTokenForTest($tenant, 'company-rental-renewal-tenant'))
        ->postJson('/api/v1/rentals/'.$activeRental->id.'/renewal-requests/'.$renewalId.'/accept')
        ->assertOk()
        ->assertJsonPath('data.renewal_request.status', 'accepted');

    expect($activeRental->fresh()->ends_on->toDateString())->toBe($newEndDate)
        ->and($activeRental->fresh()->status)->toBe('active');

    $tenantCancellationBooking = createRentoPendingBooking($property, $tenant);
    $tenantCancellationBooking->forceFill(['status' => 'approved'])->save();
    $tenantRequestedRental = Rental::query()->create([
        'booking_id' => $tenantCancellationBooking->id,
        'property_id' => $property->id,
        'tenant_id' => $tenant->id,
        'created_by_user_id' => $manager->id,
        'status' => 'confirmed',
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(30)->toDateString(),
        'rent_snapshot' => $tenantCancellationBooking->rent_snapshot ?? [
            'amount' => 4000,
            'currency' => 'EGP',
            'pricing_unit' => 'property',
            'unit_price' => 4000,
            'beds_count' => 1,
        ],
        'deposit_snapshot' => $tenantCancellationBooking->deposit_snapshot,
    ]);

    Auth::forgetGuards();

    $tenantCancellation = $this->withToken(createRentoBookingAccessTokenForTest($tenant, 'company-rental-cancellation-requester'))
        ->postJson('/api/v1/rentals/'.$tenantRequestedRental->id.'/cancellation-requests', [
            'reason' => 'I need to cancel before moving in.',
        ])
        ->assertCreated();
    $tenantCancellationId = $tenantCancellation->json('data.cancellation_request.id');

    Auth::forgetGuards();

    $this->withToken($managerToken)
        ->postJson('/api/v1/company/workspaces/'.$company->slug.'/rentals/'.$tenantRequestedRental->id.'/cancellation-requests/'.$tenantCancellationId.'/accept')
        ->assertOk()
        ->assertJsonPath('data.cancellation_request.status', 'accepted');

    expect($tenantRequestedRental->fresh()->status)->toBe('cancelled')
        ->and($tenantRequestedRental->booking()->firstOrFail()->occupancy_released_at)->not->toBeNull();
});
