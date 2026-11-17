<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_handover_id',
    'uploaded_by_user_id',
    'disk',
    'storage_path',
    'original_name',
    'mime_type',
    'size_bytes',
    'checksum_sha256',
])]
class RentalHandoverAttachment extends Model
{
    /** @return BelongsTo<RentalHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(RentalHandover::class, 'rental_handover_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
