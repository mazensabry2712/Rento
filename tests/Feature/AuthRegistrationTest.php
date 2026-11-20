<?php

use App\Models\LookupOption;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

it('wraps API validation failures in the documented response envelope', function () {
    $this->postJson('/api/v1/auth/register', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['success', 'message', 'errors' => ['full_name', 'role', 'email']]);
});

it('registers a tenant as pending without issuing an API token', function () {
    Storage::fake('local');

    $payload = [
        'full_name' => 'Mazen Sabry',
        'role' => 'tenant',
        'gender' => 'male',
        'email' => 'tenant@example.com',
        'phone' => '+201001234567',
        'national_id' => '29501011234567',
        'religion' => 'muslim',
        'password' => 'TenantPass123',
        'password_confirmation' => 'TenantPass123',
        'governorate' => 'Asyut',
        'identity_document' => UploadedFile::fake()->create('tenant-id.pdf', 120, 'application/pdf'),
        'device_name' => 'Android phone',
    ];

    $response = $this->post('/api/v1/auth/register', $payload, ['Accept' => 'application/json']);

    $response
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.full_name', 'Mazen Sabry')
        ->assertJsonPath('data.user.role', 'tenant')
        ->assertJsonPath('data.user.status', 'pending')
        ->assertJsonPath('data.user.religion', 'muslim')
        ->assertJsonMissingPath('data.token')
        ->assertJsonMissingPath('data.user.national_id')
        ->assertJsonMissingPath('data.user.password');

    $user = User::query()->where('email', 'tenant@example.com')->firstOrFail();

    expect($user->national_id)->toBe('29501011234567')
        ->and(DB::table('users')->where('id', $user->id)->value('national_id'))
        ->not->toBe('29501011234567')
        ->and($user->status)->toBe('pending')
        ->and($user->religion)->toBe('muslim')
        ->and($user->identity_verification_status)->toBe('pending');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'full_name' => 'Mazen Sabry',
        'role' => 'tenant',
        'governorate' => 'Asyut',
    ]);

    $this->assertDatabaseHas('user_documents', [
        'user_id' => $user->id,
        'document_type' => 'identity_card',
        'review_status' => 'pending',
    ]);
    Storage::disk('local')->assertExists($user->documents()->where('document_type', 'identity_card')->firstOrFail()->storage_path);
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('registers a broker with an identity document and no student-only fields', function () {
    Storage::fake('local');

    $response = $this->post('/api/v1/auth/register', [
        'full_name' => 'Broker Account',
        'role' => 'broker',
        'gender' => 'male',
        'email' => 'broker@example.com',
        'phone' => '+201001234580',
        'national_id' => '29501011234580',
        'religion' => 'muslim',
        'password' => 'BrokerPass123',
        'password_confirmation' => 'BrokerPass123',
        'identity_document' => UploadedFile::fake()->create('broker-id.pdf', 120, 'application/pdf'),
    ], ['Accept' => 'application/json']);

    $response
        ->assertCreated()
        ->assertJsonPath('data.user.role', 'broker')
        ->assertJsonPath('data.user.status', 'pending')
        ->assertJsonPath('data.user.full_name', 'Broker Account')
        ->assertJsonMissingPath('data.token')
        ->assertJsonPath('data.user.student_profile', null);

    $this->assertDatabaseHas('users', [
        'email' => 'broker@example.com',
        'role' => 'broker',
        'status' => 'pending',
        'governorate' => null,
        'phone' => '+201001234580',
    ]);

    $this->assertDatabaseHas('user_documents', [
        'user_id' => User::query()->where('email', 'broker@example.com')->value('id'),
        'document_type' => 'identity_card',
        'review_status' => 'pending',
    ]);

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('registers a student with required education details and private identity and verification documents', function () {
    Storage::fake('local');

    $payload = [
        'full_name' => 'Student User',
        'role' => 'student',
        'gender' => 'female',
        'email' => 'student@example.com',
        'phone' => '+201001234568',
        'national_id' => '29501011234568',
        'religion' => 'muslim',
        'password' => 'StudentPass123',
        'password_confirmation' => 'StudentPass123',
        'governorate' => 'Asyut',
        'university' => 'جامعة أسيوط',
        'college' => 'كلية الحاسبات والمعلومات',
        'academic_year' => '4',
        'smoking_status' => 'smoker',
        'identity_document' => UploadedFile::fake()->create(
            'student-id.pdf',
            120,
            'application/pdf',
        ),
        'verification_document' => UploadedFile::fake()->create(
            'university-card.pdf',
            120,
            'application/pdf',
        ),
    ];

    $response = $this->post('/api/v1/auth/register', $payload, [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.user.role', 'student')
        ->assertJsonPath('data.user.status', 'pending')
        ->assertJsonMissingPath('data.token')
        ->assertJsonPath('data.user.student_profile.college', 'كلية الحاسبات والمعلومات')
        ->assertJsonPath('data.user.student_profile.verification_status', 'pending');

    $user = User::query()->where('email', 'student@example.com')->firstOrFail();
    $document = $user->documents()->firstOrFail();

    $this->assertDatabaseHas('student_profiles', [
        'user_id' => $user->id,
        'university' => 'جامعة أسيوط',
        'college' => 'كلية الحاسبات والمعلومات',
        'academic_year' => '4',
        'smoking_status' => 'smoker',
        'verification_status' => 'pending',
    ]);

    $this->assertDatabaseHas('user_documents', [
        'user_id' => $user->id,
        'document_type' => 'identity_card',
        'review_status' => 'pending',
    ]);

    $this->assertDatabaseHas('user_documents', [
        'user_id' => $user->id,
        'document_type' => 'student_verification',
        'review_status' => 'pending',
    ]);

    Storage::disk('local')->assertExists($document->storage_path);
    Storage::disk('local')->assertExists($user->documents()->where('document_type', 'identity_card')->firstOrFail()->storage_path);
});

it('does not allow an administrator role through public registration', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Public Admin',
        'role' => 'admin',
        'gender' => 'male',
        'email' => 'admin@example.com',
        'phone' => '+201001234569',
        'national_id' => '29501011234569',
        'password' => 'AdminPass123',
        'password_confirmation' => 'AdminPass123',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('role');

    $this->assertDatabaseCount('users', 0);
});

it('requires student verification details when the selected role is student', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Incomplete Student',
        'role' => 'student',
        'gender' => 'female',
        'email' => 'incomplete.student@example.com',
        'phone' => '+201001234570',
        'national_id' => '29501011234570',
        'password' => 'StudentPass123',
        'password_confirmation' => 'StudentPass123',
        'governorate' => 'Asyut',
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['university', 'college', 'academic_year', 'identity_document', 'verification_document']);

    $this->assertDatabaseCount('users', 0);
});

it('does not accept a governorate for an owner during registration', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Apartment Owner',
        'role' => 'owner',
        'gender' => 'male',
        'email' => 'owner@example.com',
        'phone' => '+201001234571',
        'national_id' => '29501011234571',
        'password' => 'OwnerPass123',
        'password_confirmation' => 'OwnerPass123',
        'governorate' => 'Asyut',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('governorate');

    $this->assertDatabaseCount('users', 0);
});

it('rejects passwords that do not contain both letters and numbers', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Weak Password User',
        'role' => 'tenant',
        'gender' => 'male',
        'email' => 'weak.password@example.com',
        'phone' => '+201001234572',
        'national_id' => '29501011234572',
        'password' => 'OnlyLetters',
        'password_confirmation' => 'OnlyLetters',
        'governorate' => 'Asyut',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('password');

    $this->assertDatabaseCount('users', 0);
});

it('rejects governorate and college values that are not part of the dropdown lookups', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Invalid Lookup User',
        'role' => 'student',
        'gender' => 'female',
        'email' => 'invalid.lookups@example.com',
        'phone' => '+201001234573',
        'national_id' => '29501011234573',
        'password' => 'StudentPass123',
        'password_confirmation' => 'StudentPass123',
        'governorate' => 'Unknown Governorate',
        'college' => 'Unknown College',
        'verification_document' => UploadedFile::fake()->create(
            'student-card.pdf',
            100,
            'application/pdf',
        ),
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['governorate', 'college']);

    $this->assertDatabaseCount('users', 0);
});
