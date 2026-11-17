<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('stores a replacement student document privately and resets verification to pending', function () {
    Storage::fake('local');

    $student = User::factory()->student()->create();
    $studentProfile = $student->studentProfile()->create([
        'college' => 'Computer Science',
        'verification_status' => 'rejected',
        'rejection_reason' => 'The previous image was unclear.',
    ]);
    $token = $student->createToken('student-device');

    $response = $this->post('/api/v1/profile/verification-document', [
        'verification_document' => UploadedFile::fake()->create(
            'updated-university-card.pdf',
            120,
            'application/pdf',
        ),
    ], [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$token->plainTextToken,
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.verification_status', 'pending');

    expect($studentProfile->fresh()->verification_status)->toBe('pending')
        ->and($studentProfile->fresh()->rejection_reason)->toBeNull()
        ->and($studentProfile->fresh()->verified_at)->toBeNull();

    $document = $student->documents()->latest('id')->firstOrFail();

    expect($document->review_status)->toBe('pending')
        ->and($document->disk)->toBe('local');

    Storage::disk('local')->assertExists($document->storage_path);

    $this->assertDatabaseCount('user_documents', 1);
});

it('stores image-based student verification documents on the private local disk', function () {
    Storage::fake('all_photos');
    Storage::fake('local');

    $student = User::factory()->student()->create();
    $student->studentProfile()->create(['college' => 'Engineering']);
    $token = $student->createToken('student-device');

    $this->post('/api/v1/profile/verification-document', [
        'verification_document' => UploadedFile::fake()->image('university-card.png'),
    ], [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$token->plainTextToken,
    ])->assertCreated();

    $document = $student->documents()->latest('id')->firstOrFail();

    expect($document->disk)->toBe('local');

    Storage::disk('local')->assertExists($document->storage_path);
    Storage::disk('all_photos')->assertMissing($document->storage_path);
});

it('returns 403 when a non-student uploads a verification document', function () {
    $tenant = User::factory()->create();
    $token = $tenant->createToken('tenant-device');

    $this->post('/api/v1/profile/verification-document', [
        'verification_document' => UploadedFile::fake()->create(
            'document.pdf',
            100,
            'application/pdf',
        ),
    ], [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$token->plainTextToken,
    ])->assertForbidden();

    $this->assertDatabaseCount('user_documents', 0);
});

it('rejects unsupported verification document types', function () {
    Storage::fake('local');

    $student = User::factory()->student()->create();
    $student->studentProfile()->create([
        'college' => 'Engineering',
    ]);
    $token = $student->createToken('student-device');

    $this->post('/api/v1/profile/verification-document', [
        'verification_document' => UploadedFile::fake()->create(
            'script.txt',
            100,
            'text/plain',
        ),
    ], [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$token->plainTextToken,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verification_document');

    $this->assertDatabaseCount('user_documents', 0);
});

it('returns 401 when an unauthenticated user uploads a verification document', function () {
    $this->post('/api/v1/profile/verification-document', [
        'verification_document' => UploadedFile::fake()->create(
            'document.pdf',
            100,
            'application/pdf',
        ),
    ], [
        'Accept' => 'application/json',
    ])->assertUnauthorized();
});
