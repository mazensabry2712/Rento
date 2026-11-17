<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'property_id',
    'room_id',
    'space_label',
    'category',
    'disk',
    'storage_path',
    'sort_order',
    'is_cover',
])]
class PropertyPhoto extends Model
{
    protected function casts(): array
    {
        return [
            'is_cover' => 'boolean',
        ];
    }

    /**
     * Get the room this photo is associated with, when applicable.
     *
     * @return BelongsTo<PropertyRoom, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(PropertyRoom::class, 'room_id');
    }

    /**
     * Get the property that owns this photo.
     *
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
