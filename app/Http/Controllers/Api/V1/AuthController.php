<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AuthController extends Controller
{
    /**
     * Register a public account and issue its first API token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $storedDocumentPath = null;

        try {
            $user = DB::transaction(function () use ($request, $validated, &$storedDocumentPath): User {
                $role = UserRole::from($validated['role']);

                $user = User::create([
                    'full_name' => $validated['full_name'],
                    'role' => $role,
                    'gender' => $validated['gender'],
                    'email' => mb_strtolower($validated['email']),
                    'phone' => $validated['phone'],
                    'national_id' => $validated['national_id'],
                    'password' => $validated['password'],
                    'governorate' => $validated['governorate'] ?? null,
                ]);

                if ($role === UserRole::Student) {
                    $user->studentProfile()->create([
                        'college' => $validated['college'],
                    ]);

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

                    $user->documents()->create([
                        'document_type' => 'student_verification',
                        'disk' => 'local',
                        'storage_path' => $storedDocumentPath,
                        'original_name' => $document->getClientOriginalName(),
                        'mime_type' => $document->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $document->getSize() ?? 0,
                        'review_status' => 'pending',
                    ]);
                }

                return $user->load('studentProfile');
            });

            $token = $user->createToken($validated['device_name'] ?? 'sms-ark-mobile');

            return response()->json([
                'success' => true,
                'message' => 'Account created successfully.',
                'data' => [
                    'user' => new UserResource($user),
                    'token' => $token->plainTextToken,
                    'token_type' => 'Bearer',
                ],
            ], 201);
        } catch (Throwable $exception) {
            if (is_string($storedDocumentPath)) {
                Storage::disk('local')->delete($storedDocumentPath);
            }

            throw $exception;
        }
    }
}
