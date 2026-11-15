<?php

use App\Enums\UserRole;
use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->otherAdmin = User::factory()->create([
        'role' => UserRole::Admin,
        'status' => 'approved',
    ]);

    $this->member = User::factory()->create([
        'role' => UserRole::Student,
        'status' => 'approved',
    ]);

    $this->adminToken = $this->admin->createToken('activity-log-test')->plainTextToken;
});

it('returns an admin-only activity feed with administrator options and summary', function (): void {
    AdminActivityLog::query()->create([
        'admin_user_id' => $this->admin->id,
        'action' => 'patch',
        'path' => '/api/v1/admin/users/42/block',
        'method' => 'PATCH',
        'status_code' => 200,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test browser',
        'created_at' => now()->subMinutes(10),
    ]);

    AdminActivityLog::query()->create([
        'admin_user_id' => $this->otherAdmin->id,
        'action' => 'post',
        'path' => '/api/v1/admin/content',
        'method' => 'POST',
        'status_code' => 201,
        'ip_address' => '192.0.2.11',
        'user_agent' => 'Test browser',
        'created_at' => now()->subMinutes(5),
    ]);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('summary.total', 2)
        ->assertJsonPath('summary.admins', 2)
        ->assertJsonPath('data.0.method', 'POST')
        ->assertJsonPath('data.0.admin.name', $this->otherAdmin->full_name)
        ->assertJsonPath('data.0.admin.email', $this->otherAdmin->email)
        ->assertJsonPath('data.1.action', 'patch')
        ->assertJsonStructure(['admins' => [['id', 'name']]])
        ->assertJsonMissingPath('data.0.user_agent');
});

it('filters the activity feed by administrator, operation, date range, and searchable fields', function (): void {
    $matching = AdminActivityLog::query()->create([
        'admin_user_id' => $this->admin->id,
        'action' => 'patch',
        'path' => '/api/v1/admin/properties/activity-search-needle/availability',
        'method' => 'PATCH',
        'status_code' => 200,
        'ip_address' => '198.51.100.8',
        'created_at' => now()->subDays(2),
    ]);

    AdminActivityLog::query()->create([
        'admin_user_id' => $this->otherAdmin->id,
        'action' => 'delete',
        'path' => '/api/v1/admin/amenities/9',
        'method' => 'DELETE',
        'status_code' => 200,
        'ip_address' => '198.51.100.9',
        'created_at' => now()->subDay(),
    ]);

    AdminActivityLog::query()->create([
        'admin_user_id' => $this->admin->id,
        'action' => 'post',
        'path' => '/api/v1/admin/content',
        'method' => 'POST',
        'status_code' => 201,
        'ip_address' => '198.51.100.8',
        'created_at' => now(),
    ]);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?admin_user_id='.$this->admin->id.'&action=patch&from='.now()->subDays(3)->toDateString().'&to='.now()->subDay()->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?search=activity-search-needle')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $matching->id);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?search='.$this->admin->email)
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?search=198.51.100.9')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('rejects non-admin filter targets and unsupported operation filters', function (): void {
    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?admin_user_id='.$this->member->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('admin_user_id');

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/activity?action=get')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('action');
});

it('does not expose activity records to non-admin accounts', function (): void {
    $memberToken = $this->member->createToken('member-token')->plainTextToken;

    $this->withToken($memberToken)
        ->getJson('/api/v1/admin/activity')
        ->assertForbidden();
});
