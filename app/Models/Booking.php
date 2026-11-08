<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $property_id
 * @property int $tenant_id
 * @property string $status
 * @property int|null $duration_months
 */
#[Fillable([
    'property_id',
    'tenant_id',
    'status',
    'duration_months',
    'notes',
])]
class Booking extends Model
{
    /**
     * Get the property requested by this booking.
     *
     * Keep archived properties available to historical booking records.
     *
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /**
     * Get the student or tenant who created this booking.
     *
     * @return BelongsTo<User, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    /**
     * Get the single review submitted for this booking, if any.
     *
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
