<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\FcmDeviceTokenManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Throwable;

class AuthController extends Controller
{
    /**
     * Register a public account in pending state for administrator review.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $storedDocumentPaths = [];

        try {
            $user = DB::transaction(function () use ($request, $validated, &$storedDocumentPaths): User {
                $role = UserRole::from($validated['role']);

                $user = User::create([
                    'full_name' => $validated['full_name'],
                    'role' => $role,
                    'gender' => $validated['gender'],
                    'email' => mb_strtolower($validated['email']),
                    'phone' => $validated['phone'],
                    'guardian_phone' => $validated['guardian_phone'] ?? null,
                    'secondary_phone' => $validated['secondary_phone'] ?? null,
                    'national_id' => $validated['national_id'],
                    'religion' => $validated['religion'],
                    'password' => $validated['password'],
                    'governorate' => $validated['governorate'] ?? null,
                    'status' => 'pending',
                ]);

                if ($role === UserRole::Student) {
                    $user->studentProfile()->create([
                        'university' => $validated['university'] ?? null,
                        'college' => $validated['college'],
                        'academic_year' => $validated['academic_year'] ?? null,
                        'smoking_status' => $validated['smoking_status'] ?? null,
                    ]);

                    $document = $request->file('verification_document');

                    if (! $document instanceof UploadedFile) {
                        throw new RuntimeException('The student verification document is missing.');
                    }

                    $documentChecksum = hash_file('sha256', $document->getPathname());
                    if (! is_string($documentChecksum)) {
                        throw new RuntimeException('The student verification document checksum could not be calculated.');
                    }

                    $storedDocumentPath = $document->store(
                        'verification-documents/'.$user->id,
                        'local',
                    );

                    if (! is_string($storedDocumentPath)) {
                        throw new RuntimeException('The student verification document could not be stored.');
                    }

                    $storedDocumentPaths[] = $storedDocumentPath;

                    $user->documents()->create([
                        'document_type' => 'student_verification',
                        'disk' => 'local',
                        'storage_path' => $storedDocumentPath,
                        'original_name' => $document->getClientOriginalName(),
                        'mime_type' => $document->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $document->getSize() ?? 0,
                        'checksum_sha256' => $documentChecksum,
                        'review_status' => 'pending',
                    ]);
                }

                $identityDocument = $request->file('identity_document');
                if ($identityDocument instanceof UploadedFile) {
                    $identityChecksum = hash_file('sha256', $identityDocument->getPathname());
                    if (! is_string($identityChecksum)) {
                        throw new RuntimeException('The identity document checksum could not be calculated.');
                    }

                    $identityPath = $identityDocument->store(
                        'identity-documents/'.$user->id,
                        'local',
                    );

                    if (! is_string($identityPath)) {
                        throw new RuntimeException('The identity document could not be stored.');
                    }

                    $storedDocumentPaths[] = $identityPath;
                    $user->forceFill(['identity_verification_status' => 'pending'])->save();
                    $user->documents()->create([
                        'document_type' => 'identity_card',
                        'disk' => 'local',
                        'storage_path' => $identityPath,
                        'original_name' => basename($identityDocument->getClientOriginalName()),
                        'mime_type' => $identityDocument->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $identityDocument->getSize() ?? 0,
                        'checksum_sha256' => $identityChecksum,
                        'review_status' => 'pending',
                    ]);
                }

                if (filled($validated['fcm_token'] ?? null)) {
                    try {
                        app(FcmDeviceTokenManager::class)->register(
                            $user,
                            $validated['fcm_token'],
                            $validated['device_name'] ?? 'rento-registration',
                        );
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }

                return $user->load('studentProfile');
            });

            return response()->json([
                'success' => true,
                'message' => 'Registration completed. Your account is pending administrator approval.',
                'data' => [
                    'user' => new UserResource($user->fresh()->load('studentProfile')),
                ],
            ], 201);
        } catch (Throwable $exception) {
            foreach ($storedDocumentPaths as $storedDocumentPath) {
                Storage::disk('local')->delete($storedDocumentPath);
            }

            throw $exception;
        }
    }

    /**
     * Authenticate a user and issue a device token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::query()
            ->where('email', mb_strtolower($validated['email']))
            ->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The provided credentials are incorrect.',
            ], 401);
        }

        if ($user->role === UserRole::Business) {
            return response()->json([
                'success' => false,
                'code' => 'company_dashboard_only',
                'message' => 'This account must sign in through the RENTO company dashboard.',
            ], 403);
        }

        if ($user->status === 'pending') {
            $pendingDeviceName = $validated['device_name'] ?? 'rento-pending-mobile';

            if (filled($validated['fcm_token'] ?? null)) {
                try {
                    app(FcmDeviceTokenManager::class)->register(
                        $user,
                        $validated['fcm_token'],
                        $pendingDeviceName,
                    );
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $abilities = [];

            if (in_array($user->role, [UserRole::Student, UserRole::Tenant, UserRole::Owner, UserRole::Broker], true)
                && $user->identity_verification_status === 'rejected') {
                $abilities[] = 'identity-document:upload';
            }

            if ($user->role === UserRole::Student
                && $user->studentProfile?->verification_status === 'rejected') {
                $abilities[] = 'student-verification:upload';
            }

            if ($abilities !== []) {
                $deviceName = $validated['device_name'] ?? 'rento-document-resubmission';
                $token = $user->createToken($deviceName, $abilities, now()->addMinutes(30));

                $rejectionReasons = [];

                if (in_array('identity-document:upload', $abilities, true)) {
                    $rejectionReasons['identity_document'] = $user->documents()
                        ->where('document_type', 'identity_card')
                        ->where('review_status', 'rejected')
                        ->latest('id')
                        ->value('rejection_reason');
                }

                if (in_array('student-verification:upload', $abilities, true)) {
                    $rejectionReasons['verification_document'] = $user->studentProfile?->rejection_reason;
                }

                return response()->json([
                    'success' => true,
                    'code' => 'document_resubmission_required',
                    'message' => 'Your account remains pending. This temporary token can only upload the rejected verification document.',
                    'data' => [
                        'user' => new UserResource($user->load('studentProfile')),
                        'token' => $token->plainTextToken,
                        'token_type' => 'Bearer',
                        'expires_in' => 1800,
                        'required_uploads' => array_values(array_map(
                            fn (string $ability): string => match ($ability) {
                                'identity-document:upload' => 'identity_document',
                                'student-verification:upload' => 'verification_document',
                            },
                            $abilities,
                        )),
                        'rejection_reasons' => array_filter(
                            $rejectionReasons,
                            fn ($reason): bool => is_string($reason) && $reason !== '',
                        ),
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'code' => 'account_pending',
                'message' => 'Your account is awaiting administrator approval.',
                'data' => ['status' => 'pending'],
            ], 403);
        }

        if ($user->status === 'blocked') {
            return response()->json([
                'success' => false,
                'code' => 'account_blocked',
                'message' => 'Your account has been blocked. Contact support.',
                'data' => [
                    'status' => 'blocked',
                    'blocked_reason' => $user->blocked_reason,
                    'reason' => $user->blocked_reason,
                ],
            ], 403);
        }

        if ($user->status !== 'approved') {
            return response()->json([
                'success' => false,
                'code' => 'account_unavailable',
                'message' => 'This account is not allowed to access the application.',
            ], 403);
        }

        $tokenLifetimeInDays = ($validated['remember_me'] ?? false) ? 30 : 7;
        $deviceName = $validated['device_name'] ?? 'rento-mobile';

        $token = DB::transaction(function () use ($user, $validated, $tokenLifetimeInDays, $deviceName) {
            $user->forceFill(['last_login_at' => now()])->save();

            $token = $user->createToken(
                $deviceName,
                ['*'],
                now()->addDays($tokenLifetimeInDays),
            );

            if (filled($validated['fcm_token'] ?? null)) {
                try {
                    app(FcmDeviceTokenManager::class)->register(
                        $user,
                        $validated['fcm_token'],
                        $deviceName,
                    );
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $token;
        });

        $data = [
            'user' => new UserResource($user->load('studentProfile')),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
        ];

        // Legacy clients that do not send fcm_token keep the exact existing response shape.
        if (filled($validated['fcm_token'] ?? null)) {
            $data['fcm_token'] = $validated['fcm_token'];
        }

        return response()->json([
            'success' => true,
            'message' => 'Authenticated successfully.',
            'data' => $data,
        ]);
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            if (filled($validated['fcm_token'] ?? null)) {
                app(FcmDeviceTokenManager::class)->remove(
                    $request->user(),
                    $validated['fcm_token'],
                );
            }

            $currentToken = $request->user()->currentAccessToken();

            if ($currentToken instanceof PersonalAccessToken) {
                $currentToken->delete();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Return the authenticated user's profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($request->user()->load('studentProfile')),
            ],
        ]);
    }
}
