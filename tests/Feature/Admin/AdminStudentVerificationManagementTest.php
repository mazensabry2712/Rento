<?php

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function studentDocumentAdminToken(): string
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'approved',
    ]);

    return $admin->createToken('student-document-admin')->plainTextToken;
}

function studentVerificationDocument(User $student, array $overrides = []): UserDocument
{
    return UserDocument::query()->create(array_merge([
        'user_id' => $student->id,
        'document_type' => 'student_verification',
        'disk' => 'local',
        'storage_path' => 'verification-documents/'.$student->id.'/student-card.pdf',
        'original_name' => 'student-card.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'review_status' => 'pending',
    ], $overrides));
}

it('returns global student-document status summaries and detailed student and reviewer data', function (): void {
    $student = User::factory()->student()->create([
        'full_name' => 'Student Documents Search',
        'email' => 'student-docs@example.test',
        'phone' => '+201011122233',
        'governorate' => 'Beheira',
    ]);
    $student->studentProfile()->create([
        'college' => 'كلية الهندسة',
        'verification_status' => 'pending',
    ]);
    $reviewer = User::factory()->create([
        'role' => 'admin',
        'full_name' => 'Document Reviewer',
    ]);

    $pending = studentVerificationDocument($student, [
        'original_name' => 'current-student-card.pdf',
    ]);
    $pending->forceFill(['created_at' => now()])->save();
    $approved = studentVerificationDocument($student, [
        'review_status' => 'approved',
        'reviewed_by_admin_id' => $reviewer->id,
        'reviewed_at' => now()->subDay(),
    ]);
    $approved->forceFill(['created_at' => now()->subDay()])->save();
    $rejected = studentVerificationDocument($student, ['review_status' => 'rejected']);
    $rejected->forceFill(['created_at' => now()->subDays(2)])->save();
    studentVerificationDocument($student, ['document_type' => 'profile_avatar']);

    $this->withToken(studentDocumentAdminToken())
        ->getJson('/api/v1/admin/student-documents?status=all')
        ->assertOk()
        ->assertJsonPath('summary.total', 3)
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.approved', 1)
        ->assertJsonPath('summary.rejected', 1)
        ->assertJsonPath('data.data.0.id', $pending->id)
        ->assertJsonPath('data.data.0.student.full_name', 'Student Documents Search')
        ->assertJsonPath('data.data.0.student.email', 'student-docs@example.test')
        ->assertJsonPath('data.data.0.student.phone', '+201011122233')
        ->assertJsonPath('data.data.0.student.college', 'كلية الهندسة')
        ->assertJsonPath('data.data.0.student.governorate', 'البحيرة')
        ->assertJsonPath('data.data.0.original_name', 'current-student-card.pdf')
        ->assertJsonPath('data.data.1.reviewed_by_admin.full_name', 'Document Reviewer')
        ->assertJsonPath('data.data.1.id', $approved->id);
});

it('filters student documents by status, governorate and upload date', function (): void {
    $beheiraStudent = User::factory()->student()->create(['governorate' => 'Beheira']);
    $asyutStudent = User::factory()->student()->create(['governorate' => 'Asyut']);
    $beheiraStudent->studentProfile()->create(['college' => 'كلية التجارة']);
    $asyutStudent->studentProfile()->create(['college' => 'كلية العلوم']);

    $matching = studentVerificationDocument($beheiraStudent, [
        'created_at' => now()->subDays(2),
    ]);
    $matching->forceFill(['created_at' => now()->subDays(2)])->save();

    studentVerificationDocument($beheiraStudent, ['review_status' => 'approved']);
    studentVerificationDocument($asyutStudent, ['review_status' => 'pending']);

    $this->withToken(studentDocumentAdminToken())
        ->getJson('/api/v1/admin/student-documents?'.http_build_query([
            'status' => 'pending',
            'governorate' => 'Beheira',
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->subDay()->toDateString(),
        ]))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $matching->id);
});

it('searches student documents by student id, document id, phone, email, college and original filename', function (): void {
    $student = User::factory()->student()->create([
        'full_name' => 'Searchable Verification Student',
        'email' => 'searchable-verification@example.test',
        'phone' => '+201055501234',
    ]);
    $student->studentProfile()->create(['college' => 'كلية الحاسبات والمعلومات']);
    $document = studentVerificationDocument($student, [
        'original_name' => 'distinctive-university-card.pdf',
    ]);
    $token = studentDocumentAdminToken();

    foreach ([
        (string) $student->id,
        (string) $document->id,
        '+201055501234',
        'searchable-verification@example.test',
        'كلية الحاسبات والمعلومات',
        'distinctive-university-card.pdf',
    ] as $term) {
        $this->withToken($token)
            ->getJson('/api/v1/admin/student-documents?search='.urlencode($term))
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $document->id);
    }
});

it('rejects invalid student-document status, governorate and date filters', function (): void {
    $token = studentDocumentAdminToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/student-documents?status=cancelled')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->withToken($token)
        ->getJson('/api/v1/admin/student-documents?governorate=NotAGovernorate')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate');

    $this->withToken($token)
        ->getJson('/api/v1/admin/student-documents?from=2026-11-14&to=2026-11-13')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

it('serves student verification files only to admins and marks file responses private', function (): void {
    Storage::fake('local');

    $student = User::factory()->student()->create();
    $path = 'verification-documents/'.$student->id.'/student-card.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 test document');

    $document = studentVerificationDocument($student, [
        'storage_path' => $path,
    ]);
    $url = '/api/v1/admin/student-documents/'.$document->id.'/file';

    $this->get($url)->assertUnauthorized();

    $owner = User::factory()->owner()->create();
    $this->withToken($owner->createToken('owner-document-file')->plainTextToken)
        ->get($url)
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken(studentDocumentAdminToken())
        ->get($url)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'private, no-store, max-age=0');
});

it('does not allow an admin to review the same student document more than once', function (): void {
    $student = User::factory()->student()->create();
    $profile = $student->studentProfile()->create([
        'college' => 'كلية الهندسة',
        'verification_status' => 'pending',
    ]);
    $document = studentVerificationDocument($student, [
        'review_status' => 'approved',
    ]);

    $this->withToken(studentDocumentAdminToken())
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/approve')
        ->assertStatus(409);

    expect($profile->fresh()->verification_status)->toBe('pending');
});

it('does not expose or review non-verification documents through student verification routes', function (): void {
    $student = User::factory()->student()->create();
    $document = studentVerificationDocument($student, [
        'document_type' => 'profile_avatar',
    ]);
    $token = studentDocumentAdminToken();

    $this->withToken($token)
        ->getJson('/api/v1/admin/student-documents?status=all')
        ->assertOk()
        ->assertJsonPath('summary.total', 0)
        ->assertJsonPath('data.total', 0);

    $this->withToken($token)
        ->get('/api/v1/admin/student-documents/'.$document->id.'/file')
        ->assertNotFound();

    $this->withToken($token)
        ->postJson('/api/v1/admin/student-documents/'.$document->id.'/approve')
        ->assertNotFound();
});
