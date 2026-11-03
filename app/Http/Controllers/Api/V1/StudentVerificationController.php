<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadStudentVerificationDocumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class StudentVerificationController extends Controller
{
    /**
     * Store a new private verification document and reset review to pending.
     */
    public function store(UploadStudentVerificationDocumentRequest $request): JsonResponse
    {
        $user = $request->user();
        $document = $request->file('verification_document');

        if (! $document instanceof UploadedFile) {
            throw new RuntimeException('The student verification document is missing.');
        }

        $storedDocumentPath = $document->store(
            'verification-documents/'.$user->id,
            'local',
        );

        if (! is_string($storedDocumentPath)) {
            throw new RuntimeException('The student verification document could not be stored.');
        }

        try {
            DB::transaction(function () use ($user, $document, $storedDocumentPath): void {
                $studentProfile = $user->studentProfile()->firstOrFail();

                $user->documents()->create([
                    'document_type' => 'student_verification',
                    'disk' => 'local',
                    'storage_path' => $storedDocumentPath,
                    'original_name' => $document->getClientOriginalName(),
                    'mime_type' => $document->getMimeType() ?? 'application/octet-stream',
                    'size_bytes' => $document->getSize() ?? 0,
                    'review_status' => 'pending',
                ]);

                $studentProfile->fill([
                    'verification_status' => 'pending',
                    'verified_at' => null,
                    'verified_by_admin_id' => null,
                    'rejection_reason' => null,
                ])->save();
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedDocumentPath);

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Verification document uploaded successfully.',
            'data' => [
                'verification_status' => 'pending',
            ],
        ], 201);
    }
}
