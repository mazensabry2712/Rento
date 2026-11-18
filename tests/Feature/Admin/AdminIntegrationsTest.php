<?php

use App\Models\GoogleAuthIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    $this->adminToken = $this->admin->createToken('admin-integrations-test')->plainTextToken;
});

it('protects integration settings from guests and non-admin users', function (): void {
    $this->getJson('/api/v1/admin/integrations')->assertUnauthorized();

    $student = User::factory()->create([
        'role' => 'student',
        'status' => 'approved',
    ]);

    $this->withToken($student->createToken('student')->plainTextToken)
        ->getJson('/api/v1/admin/integrations')
        ->assertForbidden();
});

it('stores a validated Google Web Client ID and reports its configuration status', function (): void {
    $clientId = '1234567890-rento.apps.googleusercontent.com';

    $this->withToken($this->adminToken)
        ->putJson('/api/v1/admin/integrations/google', [
            'client_id' => $clientId,
            'enabled' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.google.configured', true)
        ->assertJsonPath('data.google.enabled', true)
        ->assertJsonPath('data.google.client_id', $clientId)
        ->assertJsonPath('data.google.source', 'admin_panel');

    $this->assertDatabaseHas('google_auth_integrations', [
        'client_id' => $clientId,
        'is_enabled' => true,
        'updated_by_admin_id' => $this->admin->id,
    ]);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/admin/integrations')
        ->assertOk()
        ->assertJsonPath('data.google.client_id', $clientId)
        ->assertJsonPath('data.google.enabled', true);
});

it('rejects a non-Google OAuth Client ID', function (): void {
    $this->withToken($this->adminToken)
        ->putJson('/api/v1/admin/integrations/google', [
            'client_id' => 'not-a-google-client-id',
            'enabled' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('client_id');

    $this->assertDatabaseCount('google_auth_integrations', 0);
});

it('tests Google certificate endpoint connectivity without claiming to validate the OAuth Client ID', function (): void {
    GoogleAuthIntegration::query()->create([
        'client_id' => '1234567890-rento.apps.googleusercontent.com',
        'is_enabled' => true,
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://www.googleapis.com/oauth2/v1/certs' => Http::response([
            'test-certificate-key' => 'test-certificate',
        ], 200),
    ]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/integrations/google/test')
        ->assertOk()
        ->assertJsonPath('data.connected', true)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'تم الوصول إلى شهادات Google بنجاح. هذا الاختبار لا يتحقق من صلاحية Client ID أو إعدادات Android SHA-1.');

    $this->assertDatabaseHas('google_auth_integrations', [
        'last_test_status' => 'connected',
    ]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.googleapis.com/oauth2/v1/certs');
});

it('tests Kashier merchant payment methods without returning merchant credentials', function (): void {
    config([
        'rento.payments.mode' => 'test',
        'rento.payments.merchant_id' => 'rento-test-merchant',
        'rento.payments.test_api_key' => 'rento-test-api-key',
        'rento.payments.test_secret_key' => 'rento-test-secret-key',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://test-api.kashier.io/v2/merchants/rento-test-merchant/paymentMethods' => Http::response([
            'wallet' => true,
            'fawry' => false,
        ], 200),
    ]);

    $response = $this->withToken($this->adminToken)
        ->postJson('/api/v1/admin/integrations/kashier/test')
        ->assertOk()
        ->assertJsonPath('data.connected', true)
        ->assertJsonPath('data.mode', 'test')
        ->assertJsonPath('data.available_methods.wallet', true)
        ->assertJsonPath('data.available_methods.fawry', false);

    expect($response->getContent())
        ->not->toContain('rento-test-api-key')
        ->not->toContain('rento-test-secret-key');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/paymentMethods')
        && $request->hasHeader('Authorization', 'rento-test-secret-key')
        && $request->hasHeader('api-key', 'rento-test-api-key'));
});
