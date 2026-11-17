<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'rental_id',
    'type',
    'status',
    'submitted_by_user_id',
    'confirmed_by_user_id',
    'recorded_at',
    'checklist',
    'notes',
    'confirmation_notes',
    'dispute_reason',
    'confirmed_at',
    'disputed_at',
])]
class RentalHandover extends Model
{
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'checklist' => 'array',
            'confirmed_at' => 'datetime',
            'disputed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Rental, $this> */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /** @return HasMany<RentalHandoverAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(RentalHandoverAttachment::class);
    }
}
