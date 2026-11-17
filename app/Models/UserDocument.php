<?php

namespace App\Models;

use Database\Factories\UserDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @use HasFactory<UserDocumentFactory>
 */
#[Fillable([
    'user_id',
    'document_type',
    'disk',
    'storage_path',
    'original_name',
    'mime_type',
    'size_bytes',
    'checksum_sha256',
    'review_status',
    'reviewed_by_admin_id',
    'reviewed_at',
    'rejection_reason',
])]
class UserDocument extends Model
{
    use HasFactory;

    /**
     * Get the user who owns the document.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the administrator who reviewed the document.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_admin_id');
    }
}
