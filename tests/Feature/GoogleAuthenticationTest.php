<?php

use App\Enums\UserRole;
use App\Models\GoogleAuthIntegration;
use App\Models\LookupOption;
use App\Models\User;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    LookupOption::query()->create([
        'type' => 'religion',
        'value' => 'muslim',
        'label' => 'مسلم',
        'parent_value' => '',
        'sort_order' => 0,
        'is_active' => true,
    ]);
});

function bindVerifiedGoogleIdentity(string $idToken, array $identity): void
{
    $verifier = Mockery::mock(GoogleIdTokenVerifier::class);
    $verifier->shouldReceive('verify')
        ->once()
        ->with($idToken, 'rento-web-client-id')
        ->andReturn($identity);

    app()->instance(GoogleIdTokenVerifier::class, $verifier);
}

function createGoogleOnboardingSession(string $token, array $overrides = []): void
{
    $now = now();

    DB::table('google_onboarding_sessions')->insert(array_merge([
        'token_hash' => hash('sha256', $token),
        'google_subject' => 'google-subject-123',
        'email' => 'new.google.user@example.com',
        'full_name' => 'Google User',
        'expires_at' => $now->copy()->addMinutes(30),
        'completed_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

it('returns a clear service-unavailable response when the Google client id is not configured', function () {
    config(['services.google.client_id' => null]);

    $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
    ])
        ->assertStatus(503)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'google_auth_not_configured');

    $this->assertDatabaseCount('google_onboarding_sessions', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('starts Google profile completion and stores only a hash of its one-time onboarding token', function () {
    config(['services.google.client_id' => 'rento-web-client-id']);

    bindVerifiedGoogleIdentity('google-id-token', [
        'sub' => 'google-subject-123',
        'email' => 'new.google.user@example.com',
        'full_name' => 'Google User',
    ]);

    $response = $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
        'device_name' => 'RENTO Android',
        'fcm_token' => 'fcm-device-token',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('code', 'profile_completion_required')
        ->assertJsonPath('data.google_profile.email', 'new.google.user@example.com')
        ->assertJsonPath('data.fcm_token_must_be_sent_on_complete', true)
        ->assertJsonPath('data.required_profile_fields', [
            'role',
            'gender',
            'phone',
            'national_id',
            'religion',
        ]);

    $onboardingToken = $response->json('data.onboarding_token');
    $session = DB::table('google_onboarding_sessions')->first();

    expect($onboardingToken)->toBeString()
        ->and(strlen($onboardingToken))->toBe(64)
        ->and($session)->not->toBeNull()
        ->and($session->token_hash)->toBe(hash('sha256', $onboardingToken))
        ->and($session->token_hash)->not->toBe($onboardingToken);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('does not silently link a Google identity to an existing password account by email', function () {
    config(['services.google.client_id' => 'rento-web-client-id']);

    User::factory()->create([
        'email' => 'existing.account@example.com',
    ]);

    bindVerifiedGoogleIdentity('google-id-token', [
        'sub' => 'different-google-subject',
        'email' => 'existing.account@example.com',
        'full_name' => 'Existing Account',
    ]);

    $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
    ])
        ->assertStatus(409)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'account_link_required');

    $this->assertDatabaseCount('user_social_accounts', 0);
    $this->assertDatabaseCount('google_onboarding_sessions', 0);
});

it('signs in an approved user whose Google identity is already linked', function () {
    config(['services.google.client_id' => 'rento-web-client-id']);

    $user = User::factory()->create([
        'email' => 'linked.google@example.com',
        'status' => 'approved',
    ]);

    DB::table('user_social_accounts')->insert([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'linked-google-subject',
        'email' => $user->email,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    bindVerifiedGoogleIdentity('google-id-token', [
        'sub' => 'linked-google-subject',
        'email' => $user->email,
        'full_name' => $user->full_name,
    ]);

    $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
        'device_name' => 'RENTO Android',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['token']]);

    $this->assertDatabaseCount('personal_access_tokens', 1);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('completes a tenant Google profile without issuing a full application token', function () {
    $onboardingToken = str_repeat('g', 64);
    createGoogleOnboardingSession($onboardingToken);

    Storage::fake('local');
    $response = $this->post('/api/v1/auth/google/complete', [
        'onboarding_token' => $onboardingToken,
        'role' => UserRole::Tenant->value,
        'gender' => 'female',
        'phone' => '+201001234567',
        'national_id' => '29501011234567',
        'religion' => 'muslim',
        'governorate' => 'Asyut',
        'identity_document' => UploadedFile::fake()->create('google-tenant-id.pdf', 120, 'application/pdf'),
        'device_name' => 'RENTO Android',
    ], ['Accept' => 'application/json']);

    $response
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('code', 'account_pending')
        ->assertJsonPath('data.user.email', 'new.google.user@example.com')
        ->assertJsonPath('data.user.role', 'tenant')
        ->assertJsonPath('data.user.status', 'pending')
        ->assertJsonPath('data.user.religion', 'muslim')
        ->assertJsonMissingPath('data.token');

    $user = User::query()->where('email', 'new.google.user@example.com')->firstOrFail();

    expect($user->national_id)->toBe('29501011234567')
        ->and($user->identity_verification_status)->toBe('pending');

    $this->assertDatabaseHas('user_documents', [
        'user_id' => $user->id,
        'document_type' => 'identity_card',
        'review_status' => 'pending',
    ]);

    $this->assertDatabaseHas('user_social_accounts', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'google-subject-123',
    ]);

    $this->assertDatabaseMissing('student_profiles', [
        'user_id' => $user->id,
    ]);

    $this->assertDatabaseCount('personal_access_tokens', 0);

    $session = DB::table('google_onboarding_sessions')->first();
    expect($session->completed_at)->not->toBeNull();
});

it('does not allow a Google onboarding token to create more than one account', function () {
    $onboardingToken = str_repeat('o', 64);
    createGoogleOnboardingSession($onboardingToken);

    $payload = [
        'onboarding_token' => $onboardingToken,
        'role' => 'tenant',
        'gender' => 'male',
        'phone' => '+201001234568',
        'national_id' => '29501011234568',
        'religion' => 'muslim',
        'governorate' => 'Asyut',
    ];

    Storage::fake('local');
    $firstPayload = $payload;
    $firstPayload['identity_document'] = UploadedFile::fake()->create('google-tenant-first.pdf', 120, 'application/pdf');
    $this->post('/api/v1/auth/google/complete', $firstPayload, ['Accept' => 'application/json'])
        ->assertCreated();

    $secondPayload = $payload;
    $secondPayload['identity_document'] = UploadedFile::fake()->create('google-tenant-second.pdf', 120, 'application/pdf');
    $this->post('/api/v1/auth/google/complete', $secondPayload, ['Accept' => 'application/json'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'onboarding_token_invalid');

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('user_social_accounts', 1);
});

it('rejects an expired Google onboarding token', function () {
    $onboardingToken = str_repeat('e', 64);
    createGoogleOnboardingSession($onboardingToken, [
        'expires_at' => now()->subMinute(),
    ]);

    Storage::fake('local');
    $this->post('/api/v1/auth/google/complete', [
        'onboarding_token' => $onboardingToken,
        'role' => 'tenant',
        'gender' => 'male',
        'phone' => '+201001234569',
        'national_id' => '29501011234569',
        'religion' => 'muslim',
        'governorate' => 'Asyut',
        'identity_document' => UploadedFile::fake()->create('google-expired-id.pdf', 120, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'onboarding_token_invalid');

    $this->assertDatabaseCount('users', 0);
});

it('requires both private identity and student verification documents for Google student onboarding', function () {
    $onboardingToken = str_repeat('s', 64);
    createGoogleOnboardingSession($onboardingToken);

    $this->postJson('/api/v1/auth/google/complete', [
        'onboarding_token' => $onboardingToken,
        'role' => 'student',
        'gender' => 'female',
        'phone' => '+201001234570',
        'national_id' => '29501011234570',
        'religion' => 'muslim',
        'governorate' => 'Asyut',
        'university' => 'جامعة أسيوط',
        'college' => 'كلية الحاسبات والمعلومات',
        'academic_year' => '4',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['identity_document', 'verification_document']);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('user_social_accounts', 0);
});

it('requires an authenticated matching-email account before linking Google', function () {
    config(['services.google.client_id' => 'rento-web-client-id']);

    $user = User::factory()->create([
        'email' => 'account.owner@example.com',
    ]);
    $token = $user->createToken('existing-account');

    bindVerifiedGoogleIdentity('google-id-token', [
        'sub' => 'google-for-another-email',
        'email' => 'different.person@example.com',
        'full_name' => 'Different Person',
    ]);

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/auth/google/link', [
            'id_token' => 'google-id-token',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'google_email_mismatch');

    $this->assertDatabaseCount('user_social_accounts', 0);
});

it('rejects a public Google registration attempt to create an administrator', function () {
    $onboardingToken = str_repeat('a', 64);
    createGoogleOnboardingSession($onboardingToken);

    $this->postJson('/api/v1/auth/google/complete', [
        'onboarding_token' => $onboardingToken,
        'role' => 'admin',
        'gender' => 'male',
        'phone' => '+201001234571',
        'national_id' => '29501011234571',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->assertDatabaseCount('users', 0);
});

it('uses the enabled Google Client ID configured from the Admin integrations page', function () {
    config(['services.google.client_id' => null]);

    GoogleAuthIntegration::query()->create([
        'client_id' => 'rento-web-client-id',
        'is_enabled' => true,
    ]);

    bindVerifiedGoogleIdentity('google-id-token', [
        'sub' => 'admin-configured-google-subject',
        'email' => 'admin.configured@example.com',
        'full_name' => 'Admin Configured User',
    ]);

    $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
    ])
        ->assertOk()
        ->assertJsonPath('code', 'profile_completion_required');
});

it('does not fall back to the environment Client ID when Admin disables Google Sign-In', function () {
    config(['services.google.client_id' => 'rento-web-client-id']);

    GoogleAuthIntegration::query()->create([
        'client_id' => 'rento-web-client-id',
        'is_enabled' => false,
    ]);

    $this->postJson('/api/v1/auth/google', [
        'id_token' => 'google-id-token',
    ])
        ->assertStatus(503)
        ->assertJsonPath('code', 'google_auth_not_configured');
});
