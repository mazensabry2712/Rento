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
 */
#[Fillable([
    'property_id',
    'tenant_id',
    'room_id',
    'beds_count',
    'rent_snapshot',
    'status',
    'notes',
    'deposit_snapshot',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'deposit_snapshot' => 'array',
            'rent_snapshot' => 'array',
            'beds_count' => 'integer',
        ];
    }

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
     * Get the room selected by this booking, if it is room-based.
     *
     * @return BelongsTo<PropertyRoom, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(PropertyRoom::class, 'room_id');
    }

    /**
     * Get the separate rental lifecycle created from this approved booking.
     *
     * @return HasOne<Rental, $this>
     */
    public function rental(): HasOne
    {
        return $this->hasOne(Rental::class);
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
