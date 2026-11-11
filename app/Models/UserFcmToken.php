<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property string $token_hash
 * @property string|null $device_name
 */
#[Fillable([
    'user_id',
    'token',
    'token_hash',
    'device_name',
    'last_used_at',
])]
class UserFcmToken extends Model
{
    /**
     * Encrypt the raw device token at rest.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
