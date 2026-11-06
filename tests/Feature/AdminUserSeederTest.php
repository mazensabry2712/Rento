<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

uses(LazilyRefreshDatabase::class);

it('creates an admin account from environment-backed configuration', function () {
    app()->detectEnvironment(fn () => 'production');

    config([
        'sms_ark.admin.name' => 'Configured SMS Ark Admin',
        'sms_ark.admin.email' => 'configured-admin@example.com',
        'sms_ark.admin.password' => 'StrongAdminPassword123',
    ]);

    (new AdminUserSeeder())->run();

    $admin = User::query()
        ->where('email', 'configured-admin@example.com')
        ->firstOrFail();

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->status)->toBe('approved')
        ->and($admin->full_name)->toBe('Configured SMS Ark Admin')
        ->and(Hash::check('StrongAdminPassword123', $admin->password))->toBeTrue();
});

it('refuses to promote an existing non-admin user through the admin seeder', function () {
    app()->detectEnvironment(fn () => 'production');

    $existingUser = User::factory()->owner()->create([
        'email' => 'existing-owner@example.com',
    ]);

    config([
        'sms_ark.admin.name' => 'Configured SMS Ark Admin',
        'sms_ark.admin.email' => 'existing-owner@example.com',
        'sms_ark.admin.password' => 'StrongAdminPassword123',
    ]);

    expect(fn () => (new AdminUserSeeder())->run())
        ->toThrow(RuntimeException::class);

    expect($existingUser->fresh()->role)->toBe(UserRole::Owner);
});

it('uses the requested local admin credentials and allows administrator sign-in', function () {
    app()->detectEnvironment(fn () => 'testing');

    config([
        'sms_ark.admin.name' => 'Old Configured Admin',
        'sms_ark.admin.email' => 'old-admin@example.com',
        'sms_ark.admin.password' => 'OldConfiguredPassword123',
    ]);

    (new AdminUserSeeder())->run();

    $admin = User::query()
        ->where('email', 'admin@smsark.com')
        ->firstOrFail();

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->status)->toBe('approved')
        ->and($admin->full_name)->toBe('SMSArk Admin')
        ->and(Hash::check('admin@smsark.com', $admin->password))->toBeTrue();

    $this->postJson('/admin/session', [
        'email' => 'admin@smsark.com',
        'password' => 'admin@smsark.com',
    ])->assertOk()->assertJsonPath('success', true);

    $this->assertAuthenticatedAs($admin, 'web');
});
