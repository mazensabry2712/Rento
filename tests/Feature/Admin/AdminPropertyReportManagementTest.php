<?php

use App\Models\Property;
use App\Models\PropertyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function adminReportManagementToken(User $user): string
{
    return $user->createToken('admin-report-management')->plainTextToken;
}

function adminReportManagementProperty(User $owner, array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => $owner->id,
        'title' => 'Admin report management apartment',
        'monthly_price' => 3200,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'وسط البلد',
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
        'latitude' => 31.0341,
        'longitude' => 30.4682,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
    ], $overrides));
}

function adminReportManagementRecord(Property $property, array $overrides = []): PropertyReport
{
    return PropertyReport::query()->create(array_merge([
        'property_id' => $property->id,
        'reason' => 'Please review this property listing',
        'description' => 'The submitted listing needs an administrative review.',
        'status' => 'open',
    ], $overrides));
}

it('returns global report status totals and complete admin-only review details', function (): void {
    $owner = User::factory()->owner()->create([
        'full_name' => 'Report Property Owner',
        'phone' => '+201011122233',
    ]);
    $reporter = User::factory()->student()->create([
        'full_name' => 'Report Student',
        'email' => 'report-student@example.test',
        'phone' => '+201044455566',
        'governorate' => 'Beheira',
    ]);
    $admin = User::factory()->create([
        'role' => 'admin',
        'full_name' => 'Report Review Admin',
    ]);
    $property = adminReportManagementProperty($owner);
    adminReportManagementRecord($property, ['status' => 'open']);
    adminReportManagementRecord($property, ['status' => 'resolved']);
    adminReportManagementRecord($property, ['status' => 'dismissed', 'reporter_id' => null, 'created_by_admin_id' => $admin->id]);

    $report = adminReportManagementRecord($property, [
        'reporter_id' => $reporter->id,
        'reason' => 'Incorrect apartment information',
        'description' => 'The current property photos do not match its description.',
        'admin_note' => 'The owner was contacted.',
        'status' => 'under_review',
    ]);
    $this->withToken(adminReportManagementToken($admin))
        ->getJson('/api/v1/admin/reports?status=all')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('summary.total', 4)
        ->assertJsonPath('summary.open', 1)
        ->assertJsonPath('summary.under_review', 1)
        ->assertJsonPath('summary.resolved', 1)
        ->assertJsonPath('summary.dismissed', 1)
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('data.0.id', $report->id)
        ->assertJsonPath('data.0.reporter.full_name', 'Report Student')
        ->assertJsonPath('data.0.reporter.email', 'report-student@example.test')
        ->assertJsonPath('data.0.reporter.phone', '+201044455566')
        ->assertJsonPath('data.0.reporter.governorate', 'البحيرة')
        ->assertJsonPath('data.0.property.owner.full_name', 'Report Property Owner')
        ->assertJsonPath('data.0.property.owner.phone', '+201011122233')
        ->assertJsonPath('data.0.admin_note', 'The owner was contacted.')
        ->assertJsonPath('data.0.resolved_by_admin', null);
});

it('filters reports by status, property, governorate and creation date', function (): void {
    $owner = User::factory()->owner()->create();
    $reporter = User::factory()->student()->create();
    $asyutProperty = adminReportManagementProperty($owner, [
        'governorate' => 'Asyut',
        'city' => 'Assuit',
    ]);
    $beheiraProperty = adminReportManagementProperty($owner, [
        'governorate' => 'Beheira',
        'city' => 'Damanhur',
    ]);

    $matching = adminReportManagementRecord($asyutProperty, [
        'reporter_id' => $reporter->id,
        'status' => 'open',
    ]);
    $matching->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

    adminReportManagementRecord($asyutProperty, ['status' => 'resolved']);
    adminReportManagementRecord($beheiraProperty, ['status' => 'open']);

    $admin = User::factory()->create(['role' => 'admin']);

    $this->withToken(adminReportManagementToken($admin))
        ->getJson('/api/v1/admin/reports?'.http_build_query([
            'status' => 'open',
            'property_id' => $asyutProperty->id,
            'governorate' => 'Asyut',
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->subDay()->toDateString(),
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);
});

it('searches reports by report and property IDs, property code, reporter details and report text', function (): void {
    $owner = User::factory()->owner()->create([
        'full_name' => 'Searchable Property Owner',
        'email' => 'searchable-owner@example.test',
        'phone' => '+201066677788',
    ]);
    $reporter = User::factory()->student()->create([
        'full_name' => 'Searchable Report Student',
        'email' => 'search-report@example.test',
        'phone' => '+201055501234',
    ]);
    $property = adminReportManagementProperty($owner, [
        'title' => 'Searchable Report Property',
    ]);
    $report = adminReportManagementRecord($property, [
        'reporter_id' => $reporter->id,
        'reason' => 'Unique reason for report search',
        'description' => 'Unique report description for the admin inbox.',
    ]);
    $admin = User::factory()->create(['role' => 'admin']);
    $token = adminReportManagementToken($admin);

    foreach ([
        (string) $report->id,
        (string) $property->id,
        $property->code,
        'Searchable Report Property',
        'Searchable Property Owner',
        'searchable-owner@example.test',
        '+201066677788',
        'Searchable Report Student',
        'search-report@example.test',
        '+201055501234',
        'Unique reason for report search',
        'Unique report description for the admin inbox.',
    ] as $term) {
        $this->withToken($token)
            ->getJson('/api/v1/admin/reports?search='.urlencode($term))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $report->id);
    }
});

it('returns one report with complete property, reporter, owner and resolution context', function (): void {
    $owner = User::factory()->broker()->create([
        'full_name' => 'Broker Report Owner',
        'phone' => '+201012345678',
    ]);
    $reporter = User::factory()->create(['role' => 'tenant']);
    $admin = User::factory()->create(['role' => 'admin']);
    $property = adminReportManagementProperty($owner);
    $report = adminReportManagementRecord($property, [
        'reporter_id' => $reporter->id,
        'status' => 'resolved',
        'reason' => 'Check the advertised apartment details',
        'description' => 'The stated location may be inaccurate.',
        'admin_note' => 'Checked the location with the owner.',
        'resolved_by_admin_id' => $admin->id,
        'resolved_at' => now(),
    ]);

    $this->withToken(adminReportManagementToken($admin))
        ->getJson('/api/v1/admin/reports/'.$report->id)
        ->assertOk()
        ->assertJsonPath('data.report.id', $report->id)
        ->assertJsonPath('data.report.status', 'resolved')
        ->assertJsonPath('data.report.reason', 'Check the advertised apartment details')
        ->assertJsonPath('data.report.description', 'The stated location may be inaccurate.')
        ->assertJsonPath('data.report.reporter.id', $reporter->id)
        ->assertJsonPath('data.report.property.id', $property->id)
        ->assertJsonPath('data.report.property.owner.full_name', 'Broker Report Owner')
        ->assertJsonPath('data.report.property.owner.phone', '+201012345678')
        ->assertJsonPath('data.report.resolved_by_admin.id', $admin->id)
        ->assertJsonPath('data.report.admin_note', 'Checked the location with the owner.');
});

it('rejects invalid admin report filters rather than silently broadening results', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);
    $token = adminReportManagementToken($admin);

    $this->withToken($token)
        ->getJson('/api/v1/admin/reports?status=closed')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/reports?property_id=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('property_id');

    $this->withToken($token)
        ->getJson('/api/v1/admin/reports?governorate=Unknown')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate');

    $this->withToken($token)
        ->getJson('/api/v1/admin/reports?from=2026-11-14&to=2026-11-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

it('keeps report details and reporter identity available to administrators only', function (): void {
    $owner = User::factory()->owner()->create();
    $reporter = User::factory()->student()->create();
    $property = adminReportManagementProperty($owner);
    $report = adminReportManagementRecord($property, [
        'reporter_id' => $reporter->id,
    ]);
    $url = '/api/v1/admin/reports/'.$report->id;

    $this->getJson($url)->assertUnauthorized();

    $ownerUser = User::factory()->owner()->create();
    $this->withToken(adminReportManagementToken($ownerUser))
        ->getJson($url)
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $admin = User::factory()->create(['role' => 'admin']);
    $this->withToken(adminReportManagementToken($admin))
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.report.reporter.id', $reporter->id);
});
