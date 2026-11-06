<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFcmToken;
use Illuminate\Support\Facades\DB;

class FcmDeviceTokenManager
{
    /**
     * Register a device token. A token is globally unique and belongs to one account.
     *
     * If the same installation signs in with another account, ownership moves
     * to the newly authenticated user instead of leaving a duplicate recipient.
     */
    public function register(User $user, string $token, ?string $deviceName = null): UserFcmToken
    {
        $tokenHash = hash('sha256', $token);

        return DB::transaction(function () use ($user, $token, $tokenHash, $deviceName): UserFcmToken {
            $deviceToken = UserFcmToken::query()->firstOrNew([
                'token_hash' => $tokenHash,
            ]);

            $deviceToken->forceFill([
                'user_id' => $user->id,
                'token' => $token,
                'device_name' => $deviceName,
                'last_used_at' => now(),
            ])->save();

            return $deviceToken;
        });
    }

    /**
     * Remove only the supplied token when it belongs to the authenticated user.
     */
    public function remove(User $user, string $token): void
    {
        UserFcmToken::query()
            ->where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->delete();
    }
}
