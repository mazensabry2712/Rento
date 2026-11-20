<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Attributes\\Fillable;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany;

#[Fillable([
    'property_room_id',
    'bed_number',
    'is_active',
])]
class PropertyRoomBed extends Model
{
    protected function casts(): array
    {
        return [
            'bed_number' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<PropertyRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(PropertyRoom::class, 'property_room_id');
    }

    /** @return BelongsToMany<Booking, $this> */
    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(
            Booking::class,
            'booking_room_beds',
            'property_room_bed_id',
            'booking_id',
        )->withTimestamps();
    }
}
