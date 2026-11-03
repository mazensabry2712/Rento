<?php

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('allows an admin to approve a student verification document and update the student profile', function () {
    Storage::fake('local');

    $student = User::factory()->student()->create();
    $profile = $student->studentProfile()->create([
        'college' => 'كلية الهندسة',
        'verification_status' => 'pending',
    ]);
    $path = 'verification-documents/'.$student->id.'/student-card.pdf';
    Storage::disk('local')->put($path, 'sample document');

    $document = UserDocument::query()->create([
        'user_id' => $student->id,
        'document_type' => 'student_verification',
        'disk' => 'local',
        'storage_path' => $path,
        'original_name' => 'student-card.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => 16,
        'review_status' => 'pending',
    ]);

    $admin = User::factory()->create(['role' => 'admin']);
    $adminToken = $admin->createToken('admin-device');

    $this->withToken($adminToken->plainTextToken)
        ->getJson('/api/v1/admin/student-documents')
        ->assertOk()
        ->assertJsonPath('data.data.0.id', $document->id)
        ->assertJsonPath('data.data.0.student.id', $student->id);

    $this->withToken($adminToken->plainTextToken)
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/approve')
        ->assertOk()
        ->assertJsonPath('data.verification_status', 'approved');

    expect($document->fresh()->review_status)->toBe('approved')
        ->and($document->fresh()->reviewed_by_admin_id)->toBe($admin->id)
        ->and($profile->fresh()->verification_status)->toBe('approved')
        ->and($profile->fresh()->verified_by_admin_id)->toBe($admin->id);

    Storage::disk('local')->assertExists($path);
});

it('does not allow a non-admin user to review student verification documents', function () {
    $student = User::factory()->student()->create();
    $student->studentProfile()->create([
        'college' => 'كلية العلوم',
    ]);
    $document = UserDocument::factory()->create([
        'user_id' => $student->id,
    ]);

    $owner = User::factory()->owner()->create();
    $token = $owner->createToken('owner-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/approve')
        ->assertForbidden();

    expect($document->fresh()->review_status)->toBe('pending');
});

it('requires a reason when an admin rejects a student verification document', function () {
    $student = User::factory()->student()->create();
    $student->studentProfile()->create([
        'college' => 'كلية العلوم',
    ]);
    $document = UserDocument::factory()->create([
        'user_id' => $student->id,
    ]);
    $admin = User::factory()->create(['role' => 'admin']);
    $token = $admin->createToken('admin-device');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/reject', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/reject', [
            'reason' => 'Please upload a readable university card.',
        ])
        ->assertOk()
        ->assertJsonPath('data.verification_status', 'rejected');

    expect($document->fresh()->review_status)->toBe('rejected')
        ->and($student->studentProfile()->first()->fresh()->rejection_reason)
        ->toBe('Please upload a readable university card.');
});
