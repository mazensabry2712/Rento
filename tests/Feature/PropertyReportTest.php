<?php

use App\Models\Property;
use App\Models\PropertyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function propertyReportTestProperty(User $owner, array $overrides = []): Property
{
    return Property::query()->create(array_merge([
        'user_id' => $owner->id,
        'title' => 'Property report test apartment',
        'monthly_price' => 2800,
        'rooms_count' => 2,
        'bathrooms_count' => 1,
        'property_type' => 'tenant',
        'district' => 'Asyut',
        'latitude' => 27.18096,
        'longitude' => 31.18368,
        'status' => 'approved',
        'is_approved' => true,
        'submitted_at' => now(),
        'reviewed_at' => now(),
        'availability_status' => 'available',
    ], $overrides));
}

function propertyReportTestToken(User $user): string
{
    return $user->createToken('property-report-test')->plainTextToken;
}

it('requires authentication and approved accounts for property reports', function () {
    $this->postJson('/api/v1/properties/1/reports', ['reason' => 'Incorrect information.'])
        ->assertUnauthorized();

    $this->getJson('/api/v1/admin/reports')->assertUnauthorized();
    $this->postJson('/api/v1/admin/reports', [])->assertUnauthorized();
    $this->patchJson('/api/v1/admin/reports/1/status', ['status' => 'resolved'])
        ->assertUnauthorized();
});

it('allows a student to report an approved property without controlling report ownership or status', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $anotherUser = User::factory()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $property = propertyReportTestProperty($owner);

    $this->withToken(propertyReportTestToken($student))
        ->postJson('/api/v1/properties/'.$property->id.'/reports', [
            'reason' => 'Incorrect property information',
            'description' => 'The listed room count does not match the photos.',
            'reporter_id' => $anotherUser->id,
            'created_by_admin_id' => $admin->id,
            'status' => 'resolved',
            'admin_note' => 'Injected note',
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.report.property_id', $property->id)
        ->assertJsonPath('data.report.status', 'open')
        ->assertJsonPath('data.report.reason', 'Incorrect property information')
        ->assertJsonMissingPath('data.report.reporter');

    $this->assertDatabaseHas('property_reports', [
        'property_id' => $property->id,
        'reporter_id' => $student->id,
        'created_by_admin_id' => null,
        'status' => 'open',
        'admin_note' => null,
    ]);
});

it('does not allow users to report pending, rejected or archived properties', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $token = propertyReportTestToken($student);

    $pending = propertyReportTestProperty($owner, [
        'status' => 'pending',
        'is_approved' => false,
    ]);
    $rejected = propertyReportTestProperty($owner, [
        'status' => 'cancelled',
        'is_approved' => false,
        'reviewed_at' => now(),
    ]);
    $archived = propertyReportTestProperty($owner);
    $archived->delete();

    foreach ([999999, $pending->id, $rejected->id, $archived->id] as $propertyId) {
        $this->withToken($token)
            ->postJson('/api/v1/properties/'.$propertyId.'/reports', [
                'reason' => 'Please review this listing.',
            ])
            ->assertNotFound();
    }

    $this->assertDatabaseCount('property_reports', 0);
});

it('allows tenants and owners to report approved properties as well as students', function () {
    $owner = User::factory()->owner()->create();
    $tenant = User::factory()->create();
    $anotherOwner = User::factory()->owner()->create();
    $property = propertyReportTestProperty($anotherOwner);

    $this->withToken(propertyReportTestToken($tenant))
        ->postJson('/api/v1/properties/'.$property->id.'/reports', [
            'reason' => 'Please verify the monthly rent.',
        ])
        ->assertCreated();

    $this->app['auth']->forgetGuards();

    $this->withToken(propertyReportTestToken($owner))
        ->postJson('/api/v1/properties/'.$property->id.'/reports', [
            'reason' => 'Please review the property description.',
        ])
        ->assertCreated();

    $this->app['auth']->forgetGuards();

    $broker = User::factory()->broker()->create();

    $this->withToken(propertyReportTestToken($broker))
        ->postJson('/api/v1/properties/'.$property->id.'/reports', [
            'reason' => 'Please verify the apartment details.',
        ])
        ->assertCreated();

    $this->assertDatabaseCount('property_reports', 3);
});

it('validates report reason and description without accepting an arbitrary status', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = propertyReportTestProperty($owner);

    $this->withToken(propertyReportTestToken($student))
        ->postJson('/api/v1/properties/'.$property->id.'/reports', [
            'reason' => 'ab',
            'description' => str_repeat('x', 2001),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason', 'description']);

    $this->assertDatabaseCount('property_reports', 0);
});

it('allows only administrators to list reports and see reporter identity', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $property = propertyReportTestProperty($owner);
    $report = PropertyReport::query()->create([
        'property_id' => $property->id,
        'reporter_id' => $student->id,
        'reason' => 'Potentially misleading listing',
        'description' => 'Please verify this listing.',
        'status' => 'open',
    ]);

    $this->withToken(propertyReportTestToken($student))
        ->getJson('/api/v1/admin/reports')
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken(propertyReportTestToken($admin))
        ->getJson('/api/v1/admin/reports?status=open&property_id='.$property->id)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $report->id)
        ->assertJsonPath('data.0.property.title', $property->title)
        ->assertJsonPath('data.0.reporter.id', $student->id)
        ->assertJsonPath('data.0.reporter.full_name', $student->full_name)
        ->assertJsonPath('data.0.reporter.role', 'student')
        ->assertJsonPath('meta.total', 1);
});

it('allows an administrator to create a manual property flag without a user reporter', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $property = propertyReportTestProperty($owner, ['status' => 'pending', 'is_approved' => false]);

    $this->withToken(propertyReportTestToken($admin))
        ->postJson('/api/v1/admin/reports', [
            'property_id' => $property->id,
            'reason' => 'Manual review required',
            'description' => 'Flagged during an administrative review.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.report.status', 'open')
        ->assertJsonPath('data.report.reporter', null)
        ->assertJsonPath('data.report.created_by_admin.id', $admin->id);

    $this->assertDatabaseHas('property_reports', [
        'property_id' => $property->id,
        'reporter_id' => null,
        'created_by_admin_id' => $admin->id,
        'status' => 'open',
    ]);
});

it('allows administrators to update report status and records resolution audit fields', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $property = propertyReportTestProperty($owner);
    $report = PropertyReport::query()->create([
        'property_id' => $property->id,
        'reporter_id' => User::factory()->student()->create()->id,
        'reason' => 'Review property photos',
        'status' => 'open',
    ]);
    $token = propertyReportTestToken($admin);

    $this->withToken($token)
        ->patchJson('/api/v1/admin/reports/'.$report->id.'/status', [
            'status' => 'resolved',
            'admin_note' => 'The listing was reviewed and corrected.',
        ])
        ->assertOk()
        ->assertJsonPath('data.report.status', 'resolved')
        ->assertJsonPath('data.report.admin_note', 'The listing was reviewed and corrected.')
        ->assertJsonPath('data.report.resolved_by_admin.id', $admin->id);

    expect($report->fresh()->resolved_by_admin_id)->toBe($admin->id)
        ->and($report->fresh()->resolved_at)->not->toBeNull();

    $this->withToken($token)
        ->patchJson('/api/v1/admin/reports/'.$report->id.'/status', [
            'status' => 'under_review',
        ])
        ->assertOk()
        ->assertJsonPath('data.report.status', 'under_review')
        ->assertJsonPath('data.report.admin_note', 'The listing was reviewed and corrected.')
        ->assertJsonPath('data.report.resolved_by_admin', null)
        ->assertJsonPath('data.report.resolved_at', null);

    expect($report->fresh()->resolved_by_admin_id)->toBeNull()
        ->and($report->fresh()->resolved_at)->toBeNull();
});

it('rejects unknown report statuses and prevents non-admin status changes', function () {
    $owner = User::factory()->owner()->create();
    $student = User::factory()->student()->create();
    $property = propertyReportTestProperty($owner);
    $report = PropertyReport::query()->create([
        'property_id' => $property->id,
        'reporter_id' => $student->id,
        'reason' => 'Check this listing',
        'status' => 'open',
    ]);

    $this->withToken(propertyReportTestToken($student))
        ->patchJson('/api/v1/admin/reports/'.$report->id.'/status', [
            'status' => 'closed',
        ])
        ->assertForbidden();

    $admin = User::factory()->create(['role' => 'admin']);
    $this->app['auth']->forgetGuards();

    $this->withToken(propertyReportTestToken($admin))
        ->patchJson('/api/v1/admin/reports/'.$report->id.'/status', [
            'status' => 'closed',
        ])
        ->assertUnprocessable();

    expect($report->fresh()->status)->toBe('open');
});
