<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\GoogleAuthIntegration;
use App\Models\User;
use App\Rules\EgyptianMobilePhone;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\FcmDeviceTokenManager;
use App\Support\LookupCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class GoogleAuthController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ]);

        $identity = $this->verifiedIdentity($validated['id_token']);

        if ($identity instanceof JsonResponse) {
            return $identity;
        }

        $social = DB::table('user_social_accounts')
            ->where('provider', 'google')
            ->where('provider_user_id', $identity['subject'])
            ->first();

        if ($social !== null) {
            $user = User::query()->findOrFail($social->user_id);

            return $this->issueToken($user, $validated);
        }

        if (User::query()->where('email', $identity['email'])->exists()) {
            return response()->json([
                'success' => false,
                'code' => 'account_link_required',
                'message' => 'Sign in with your existing RENTO method, then link Google from the authenticated account.',
            ], 409);
        }

        $onboardingToken = Str::random(64);
        DB::table('google_onboarding_sessions')
            ->where('google_subject', $identity['subject'])
            ->delete();

        DB::table('google_onboarding_sessions')->insert([
            'token_hash' => hash('sha256', $onboardingToken),
            'google_subject' => $identity['subject'],
            'email' => $identity['email'],
            'full_name' => $identity['full_name'],
            'expires_at' => now()->addMinutes(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'code' => 'profile_completion_required',
            'message' => 'Complete your RENTO profile to finish Google registration.',
            'data' => [
                'onboarding_token' => $onboardingToken,
                'expires_at' => now()->addMinutes(30)->toISOString(),
                'fcm_token_must_be_sent_on_complete' => filled($validated['fcm_token'] ?? null),
                'google_profile' => [
                    'full_name' => $identity['full_name'],
                    'email' => $identity['email'],
                ],
                'required_profile_fields' => [
                    'role', 'gender', 'phone', 'national_id', 'religion',
                ],
                'role_required_profile_fields' => [
                    'student' => ['governorate', 'university', 'college', 'academic_year'],
                    'tenant' => ['governorate'],
                    'owner' => [],
                    'broker' => [],
                ],
                'identity_document_required_for' => ['student', 'tenant', 'owner', 'broker'],
                'student_verification_document_required_for' => ['student'],
                'role_profile_fields' => [
                    'student' => ['governorate', 'university', 'college', 'academic_year'],
                    'tenant' => ['governorate'],
                    'owner' => [],
                    'broker' => [],
                ],
                'optional_role_profile_fields' => [
                    'student' => ['smoking_status'],
                    'tenant' => [],
                    'owner' => [],
                    'broker' => [],
                ],
            ],
        ]);
    }

    public function complete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'onboarding_token' => ['required', 'string', 'max:128'],
            'role' => ['required', 'string', Rule::in(UserRole::publicRegistrationValues())],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'phone' => ['required', 'string', new EgyptianMobilePhone],
            'national_id' => ['required', 'string', 'digits:14'],
            'religion' => ['required', 'string', Rule::in(app(LookupCatalog::class)->religionValues()), 'max:100'],
            'guardian_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone],
            'secondary_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone],
            'governorate' => [
                'required_if:role,student,tenant',
                'string',
                Rule::in(array_column(config('rento.lookups.governorates', []), 'value')),
                'prohibited_if:role,owner,broker',
            ],
            'university' => ['required_if:role,student', 'string', 'max:255', 'prohibited_unless:role,student'],
            'college' => [
                'required_if:role,student',
                'string',
                Rule::in(array_column(config('rento.lookups.colleges', []), 'value')),
                'prohibited_unless:role,student',
            ],
            'academic_year' => [
                'required_if:role,student',
                'string',
                Rule::in(['1', '2', '3', '4', '5', '6', 'graduate']),
                'prohibited_unless:role,student',
            ],
            'smoking_status' => ['sometimes', 'nullable', 'string', Rule::in(['smoker', 'non_smoker']), 'prohibited_unless:role,student'],
            'identity_document' => ['required_if:role,student,tenant,owner,broker', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'verification_document' => ['required_if:role,student', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120', 'prohibited_unless:role,student'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ]);

        if ($validated['role'] === UserRole::Student->value) {
            $collegeMatchesUniversity = collect(config('rento.lookups.colleges', []))->contains(
                fn (array $college): bool => ($college['value'] ?? null) === $validated['college']
                    && ($college['university'] ?? null) === $validated['university'],
            );

            if (! $collegeMatchesUniversity) {
                throw ValidationException::withMessages([
                    'college' => ['The selected college does not belong to the selected university.'],
                ]);
            }
        }

        $session = DB::table('google_onboarding_sessions')
            ->where('token_hash', hash('sha256', $validated['onboarding_token']))
            ->whereNull('completed_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($session === null) {
            return response()->json([
                'success' => false,
                'code' => 'onboarding_token_invalid',
                'message' => 'The Google profile completion session is invalid or expired. Start Google sign-in again.',
            ], 401);
        }

        if (User::query()->where('email', $session->email)->exists()) {
            return response()->json([
                'success' => false,
                'code' => 'account_already_exists',
                'message' => 'An account already exists for this Google email. Sign in with that account and link Google.',
            ], 409);
        }

        $storedPaths = [];

        try {
            $user = DB::transaction(function () use ($request, $validated, $session, &$storedPaths): User {
                $lockedSession = DB::table('google_onboarding_sessions')
                    ->where('id', $session->id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedSession === null || $lockedSession->completed_at !== null || now()->greaterThan($lockedSession->expires_at)) {
                    throw ValidationException::withMessages([
                        'onboarding_token' => ['This profile completion session has already been used or has expired.'],
                    ]);
                }

                $role = UserRole::from($validated['role']);
                $user = User::create([
                    'full_name' => $session->full_name,
                    'email' => mb_strtolower($session->email),
                    'password' => Str::random(64),
                    'role' => $role,
                    'gender' => $validated['gender'],
                    'phone' => $validated['phone'],
                    'guardian_phone' => $validated['guardian_phone'] ?? null,
                    'secondary_phone' => $validated['secondary_phone'] ?? null,
                    'national_id' => $validated['national_id'],
                    'religion' => $validated['religion'],
                    'governorate' => $validated['governorate'] ?? null,
                    'identity_verification_status' => $request->file('identity_document') !== null ? 'pending' : 'not_submitted',
                    'status' => 'pending',
                ]);

                if ($role === UserRole::Student) {
                    $user->studentProfile()->create([
                        'university' => $validated['university'],
                        'college' => $validated['college'],
                        'academic_year' => $validated['academic_year'],
                        'smoking_status' => $validated['smoking_status'] ?? null,
                    ]);
                }

                $identityDocument = $request->file('identity_document');
                if ($identityDocument !== null) {
                    $identityChecksum = hash_file('sha256', $identityDocument->getPathname());
                    if (! is_string($identityChecksum)) {
                        throw new RuntimeException('The identity document checksum could not be calculated.');
                    }

                    $identityPath = $identityDocument->store('identity-documents/'.$user->id, 'local');
                    if (! is_string($identityPath)) {
                        throw new RuntimeException('The identity document could not be stored.');
                    }
                    $storedPaths[] = $identityPath;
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
                    $user->forceFill(['identity_verification_status' => 'pending'])->save();
                }

                if ($request->file('verification_document') !== null) {
                    $verificationDocument = $request->file('verification_document');
                    $verificationChecksum = hash_file('sha256', $verificationDocument->getPathname());
                    if (! is_string($verificationChecksum)) {
                        throw new RuntimeException('The student verification document checksum could not be calculated.');
                    }

                    $verificationPath = $verificationDocument->store('verification-documents/'.$user->id, 'local');
                    if (! is_string($verificationPath)) {
                        throw new RuntimeException('The student verification document could not be stored.');
                    }
                    $storedPaths[] = $verificationPath;

                    $user->documents()->create([
                        'document_type' => 'student_verification',
                        'disk' => 'local',
                        'storage_path' => $verificationPath,
                        'original_name' => basename($verificationDocument->getClientOriginalName()),
                        'mime_type' => $verificationDocument->getMimeType() ?? 'application/octet-stream',
                        'size_bytes' => $verificationDocument->getSize() ?? 0,
                        'checksum_sha256' => $verificationChecksum,
                        'review_status' => 'pending',
                    ]);
                }

                DB::table('user_social_accounts')->insert([
                    'user_id' => $user->id,
                    'provider' => 'google',
                    'provider_user_id' => $lockedSession->google_subject,
                    'email' => $lockedSession->email,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('google_onboarding_sessions')
                    ->where('id', $lockedSession->id)
                    ->update(['completed_at' => now(), 'updated_at' => now()]);

                return $user;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if (filled($validated['fcm_token'] ?? null)) {
            try {
                app(FcmDeviceTokenManager::class)->register(
                    $user,
                    $validated['fcm_token'],
                    $validated['device_name'] ?? 'rento-google-mobile',
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $completionMessage = $user->identity_verification_status === 'pending'
            ? 'Profile completed successfully. Your account and submitted identity documents are awaiting administrator review.'
            : 'Profile completed successfully. Your account is awaiting administrator review.';

        return response()->json([
            'success' => true,
            'code' => 'account_pending',
            'message' => $completionMessage,
            'data' => [
                'user' => new UserResource($user->fresh()->load('studentProfile')),
                'identity_verification_status' => $user->identity_verification_status,
            ],
        ], 201);
    }

    public function link(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
        ]);

        $identity = $this->verifiedIdentity($validated['id_token']);
        if ($identity instanceof JsonResponse) {
            return $identity;
        }

        if (mb_strtolower($identity['email']) !== mb_strtolower((string) $request->user()->email)) {
            return response()->json([
                'success' => false,
                'code' => 'google_email_mismatch',
                'message' => 'The verified Google email must match the signed-in RENTO account.',
            ], 422);
        }

        $existing = DB::table('user_social_accounts')
            ->where('provider', 'google')
            ->where('provider_user_id', $identity['subject'])
            ->first();

        if ($existing !== null && (int) $existing->user_id !== (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'This Google account is already linked to another RENTO account.',
            ], 409);
        }

        $existingUserLink = DB::table('user_social_accounts')
            ->where('user_id', $request->user()->id)
            ->where('provider', 'google')
            ->first();

        if ($existingUserLink !== null && $existingUserLink->provider_user_id !== $identity['subject']) {
            return response()->json([
                'success' => false,
                'code' => 'google_account_already_linked',
                'message' => 'A different Google account is already linked to this RENTO account.',
            ], 409);
        }

        DB::table('user_social_accounts')->updateOrInsert(
            ['provider' => 'google', 'provider_user_id' => $identity['subject']],
            [
                'user_id' => $request->user()->id,
                'email' => $identity['email'],
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Google account linked successfully.',
        ]);
    }

    /**
     * Verify the Google ID token server-side. Client-supplied email/profile fields are never trusted.
     *
     * @return array{subject:string,email:string,full_name:string}|JsonResponse
     */
    private function verifiedIdentity(string $idToken): array|JsonResponse
    {
        $integration = GoogleAuthIntegration::query()->first();
        $clientId = $integration === null
            ? (string) config('services.google.client_id')
            : ($integration->is_enabled ? $integration->client_id : '');

        if ($clientId === '') {
            return response()->json([
                'success' => false,
                'code' => 'google_auth_not_configured',
                'message' => 'Google sign-in is not configured on the RENTO server.',
            ], 503);
        }

        try {
            $identity = app(GoogleIdTokenVerifier::class)->verify($idToken, $clientId);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'code' => 'google_token_invalid',
                'message' => 'The Google ID token is invalid, expired, or could not be verified.',
            ], 401);
        }

        return [
            'subject' => $identity['sub'],
            'email' => $identity['email'],
            'full_name' => $identity['full_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function issueToken(User $user, array $validated): JsonResponse
    {
        if ($user->role === UserRole::Business) {
            return response()->json([
                'success' => false,
                'code' => 'company_dashboard_only',
                'message' => 'This account must sign in through the RENTO company dashboard.',
            ], 403);
        }

        if ($user->status === 'pending') {
            $pendingDeviceName = $validated['device_name'] ?? 'rento-google-pending';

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
                $deviceName = $validated['device_name'] ?? 'rento-google-resubmission';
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
        }

        if ($user->status !== 'approved') {
            $code = $user->status === 'pending' ? 'account_pending' : 'account_blocked';

            return response()->json([
                'success' => false,
                'code' => $code,
                'message' => $user->status === 'pending'
                    ? 'Your account is awaiting administrator approval.'
                    : 'Your account is not allowed to access the application.',
                'data' => ['status' => $user->status],
            ], 403);
        }

        $deviceName = $validated['device_name'] ?? 'rento-google-mobile';
        $token = DB::transaction(function () use ($user, $validated, $deviceName) {
            $user->forceFill(['last_login_at' => now()])->save();
            $created = $user->createToken($deviceName, ['*'], now()->addDays(7));

            if (filled($validated['fcm_token'] ?? null)) {
                try {
                    app(FcmDeviceTokenManager::class)->register($user, $validated['fcm_token'], $deviceName);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $created;
        });

        $data = [
            'user' => new UserResource($user->load('studentProfile')),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
        ];

        if (filled($validated['fcm_token'] ?? null)) {
            $data['fcm_token'] = $validated['fcm_token'];
        }

        return response()->json([
            'success' => true,
            'message' => 'Authenticated successfully with Google.',
            'data' => $data,
        ]);
    }
}
