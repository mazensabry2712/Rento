<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserDocument;
use App\Http\Requests\Api\V1\UploadStudentVerificationDocumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class StudentVerificationController extends Controller
{
    /**
     * Store a new private verification document and reset review to pending.
     */
    public function store(UploadStudentVerificationDocumentRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->studentProfile?->verification_status === 'approved') {
            throw new ConflictHttpException('Student verification is already approved. Contact RENTO support if an updated document is required.');
        }

        if ($user->status !== 'approved') {
            abort_unless($user->tokenCan('student-verification:upload'), 403);
        }

        $document = $request->file('verification_document');

        if (! $document instanceof UploadedFile) {
            throw new RuntimeException('The student verification document is missing.');
        }

        $checksum = hash_file('sha256', $document->getPathname());
        if (! is_string($checksum)) {
            throw new RuntimeException('The student verification document checksum could not be calculated.');
        }

        $disk = 'local';

        $storedDocumentPath = $document->store(
            'verification-documents/'.$user->id,
            $disk,
        );

        if (! is_string($storedDocumentPath)) {
            throw new RuntimeException('The student verification document could not be stored.');
        }

        try {
            DB::transaction(function () use ($user, $document, $storedDocumentPath, $disk, $checksum): void {
                $lockedUser = \App\Models\User::query()->lockForUpdate()->findOrFail($user->id);

                $lockedProfile = $lockedUser->studentProfile()->firstOrFail();
                if ($lockedProfile->verification_status === 'approved') {
                    throw new ConflictHttpException('Student verification is already approved. Contact RENTO support if an updated document is required.');
                }

                if (UserDocument::query()
                    ->where('user_id', $lockedUser->id)
                    ->where('document_type', 'student_verification')
                    ->where('review_status', 'pending')
                    ->exists()) {
                    throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException(
                        'A student verification document is already waiting for review.',
                    );
                }

                $studentProfile = $lockedProfile;

                $lockedUser->documents()->create([
                    'document_type' => 'student_verification',
                    'disk' => $disk,
                    'storage_path' => $storedDocumentPath,
                    'original_name' => basename($document->getClientOriginalName()),
                    'mime_type' => $document->getMimeType() ?? 'application/octet-stream',
                    'size_bytes' => $document->getSize() ?? 0,
                    'checksum_sha256' => $checksum,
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
            Storage::disk($disk)->delete($storedDocumentPath);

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
