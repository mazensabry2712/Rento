<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_id',
    'requested_by_user_id',
    'responded_by_user_id',
    'status',
    'previous_ends_on',
    'proposed_ends_on',
    'notes',
    'response_notes',
    'responded_at',
    'withdrawn_at',
])]
class RentalRenewalRequest extends Model
{
    protected function casts(): array
    {
        return [
            'previous_ends_on' => 'date:Y-m-d',
            'proposed_ends_on' => 'date:Y-m-d',
            'responded_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Rental, $this> */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_user_id');
    }
}
