<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    'booking_mode',
    'rent_snapshot',
    'status',
    'notes',
    'deposit_snapshot',
    'occupancy_released_at',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'deposit_snapshot' => 'array',
            'rent_snapshot' => 'array',
            'beds_count' => 'integer',
            'occupancy_released_at' => 'datetime',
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
     * Individual seats reserved by this booking. A bed booking has one or more seats;
     * a whole-room booking has every active seat in the room.
     *
     * @return BelongsToMany<PropertyRoomBed, $this>
     */
    public function beds(): BelongsToMany
    {
        return $this->belongsToMany(
            PropertyRoomBed::class,
            'booking_room_beds',
            'booking_id',
            'property_room_bed_id',
        )->withTimestamps()->orderBy('bed_number');
    }

    /**
     * Get rental proposals created from this approved booking.
     * Declined/cancelled proposals remain as history; only one may be open at a time.
     *
     * @return HasMany<Rental, $this>
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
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
