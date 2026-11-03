<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordOtpRequest;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use App\Http\Requests\Api\V1\VerifyPasswordResetOtpRequest;
use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetOtpController extends Controller
{
    private const GENERIC_FORGOT_MESSAGE = 'If the account exists, a password reset code has been sent.';

    /**
     * Send a short-lived password reset code without revealing whether an email exists.
     */
    public function forgot(ForgotPasswordOtpRequest $request): JsonResponse
    {
        $email = mb_strtolower($request->validated('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            $otp = DB::transaction(function () use ($email, $user): ?string {
                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($lockedUser === null) {
                    return null;
                }

                $now = now();
                $existingRecord = DB::table('password_reset_otps')
                    ->where('email', $email)
                    ->first();

                $canSendAnotherCode = $existingRecord === null
                    || Carbon::parse($existingRecord->sent_at)->addSeconds(60)->lessThanOrEqualTo($now);

                if (! $canSendAnotherCode) {
                    return null;
                }

                $otp = (string) random_int(1000, 9999);

                while ($existingRecord !== null && Hash::check($otp, $existingRecord->otp_hash)) {
                    $otp = (string) random_int(1000, 9999);
                }

                DB::table('password_reset_otps')->updateOrInsert(
                    ['email' => $email],
                    [
                        'otp_hash' => Hash::make($otp),
                        'expires_at' => $now->copy()->addMinutes(5),
                        'sent_at' => $now,
                        'attempts' => 0,
                        'verified_at' => null,
                        'reset_token_hash' => null,
                        'reset_token_expires_at' => null,
                        'created_at' => $existingRecord?->created_at ?? $now,
                        'updated_at' => $now,
                    ],
                );

                return $otp;
            });

            if ($otp !== null) {
                Mail::to($user->email)->send(new PasswordResetOtpMail($otp));
            }
        }

        return response()->json([
            'success' => true,
            'message' => self::GENERIC_FORGOT_MESSAGE,
        ]);
    }

    /**
     * Verify the code and issue a short-lived, one-time reset token.
     */
    public function verify(VerifyPasswordResetOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = mb_strtolower($validated['email']);
        $otp = $validated['otp'];

        $resetToken = DB::transaction(function () use ($email, $otp): ?string {
            $record = DB::table('password_reset_otps')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                $record === null
                || Carbon::parse($record->expires_at)->lessThanOrEqualTo(now())
                || $record->attempts >= 5
                || $record->verified_at !== null
            ) {
                return null;
            }

            if (! Hash::check($otp, $record->otp_hash)) {
                DB::table('password_reset_otps')
                    ->where('email', $email)
                    ->increment('attempts', 1, ['updated_at' => now()]);

                return null;
            }

            $plainTextResetToken = Str::random(64);

            DB::table('password_reset_otps')
                ->where('email', $email)
                ->update([
                    'verified_at' => now(),
                    'reset_token_hash' => Hash::make($plainTextResetToken),
                    'reset_token_expires_at' => now()->addMinutes(10),
                    'updated_at' => now(),
                ]);

            return $plainTextResetToken;
        });

        if ($resetToken === null) {
            throw ValidationException::withMessages([
                'otp' => 'The verification code is invalid or expired.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Verification completed successfully.',
            'data' => [
                'reset_token' => $resetToken,
            ],
        ]);
    }

    /**
     * Change the account password and revoke all previously issued API tokens.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = mb_strtolower($validated['email']);

        $passwordWasReset = DB::transaction(function () use ($email, $validated): bool {
            $record = DB::table('password_reset_otps')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                $record === null
                || $record->verified_at === null
                || $record->reset_token_hash === null
                || $record->reset_token_expires_at === null
                || Carbon::parse($record->reset_token_expires_at)->lessThanOrEqualTo(now())
                || ! Hash::check($validated['reset_token'], $record->reset_token_hash)
            ) {
                return false;
            }

            $user = User::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return false;
            }

            $user->forceFill([
                'password' => $validated['password'],
            ])->save();

            $user->tokens()->delete();

            DB::table('password_reset_otps')
                ->where('email', $email)
                ->delete();

            return true;
        });

        if (! $passwordWasReset) {
            throw ValidationException::withMessages([
                'reset_token' => 'The password reset token is invalid or expired.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully.',
        ]);
    }
}
