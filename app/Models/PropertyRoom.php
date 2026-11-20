<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'property_id',
    'room_number',
    'name',
    'monthly_price',
    'pricing_unit',
    'beds_count',
    'whole_room_discount_percent',
    'deposit_per_bed_amount',
    'deposit_per_bed_terms',
    'has_window',
    'has_balcony',
    'has_ac',
    'has_fan',
    'has_private_bathroom',
    'has_desk',
    'has_wardrobe',
    'is_active',
    'notes',
])]
class PropertyRoom extends Model
{
    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'beds_count' => 'integer',
            'whole_room_discount_percent' => 'decimal:2',
            'deposit_per_bed_amount' => 'decimal:2',
            'room_number' => 'integer',
            'has_window' => 'boolean',
            'has_balcony' => 'boolean',
            'has_ac' => 'boolean',
            'has_fan' => 'boolean',
            'has_private_bathroom' => 'boolean',
            'has_desk' => 'boolean',
            'has_wardrobe' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'room_id');
    }

    /**
     * Physical seats that can be selected individually or reserved together.
     *
     * @return HasMany<PropertyRoomBed, $this>
     */
    public function beds(): HasMany
    {
        return $this->hasMany(PropertyRoomBed::class, 'property_room_id')
            ->where('is_active', true)
            ->withExists([
                'bookings as is_reserved' => fn (Builder $bookings) => $bookings
                    ->whereIn('bookings.status', ['pending', 'approved'])
                    ->whereNull('bookings.occupancy_released_at'),
            ])
            ->orderBy('bed_number');
    }

    /** @return HasMany<PropertyPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class, 'room_id')->orderBy('sort_order');
    }
}
