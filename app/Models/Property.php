<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $slug
 * @property bool $is_approved
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 */
#[Fillable([
    'user_id',
    'title',
    'monthly_price',
    'rooms_count',
    'bathrooms_count',
    'property_type',
    'district',
    'notes',
    'latitude',
    'longitude',
    'capacity',
    'housing_type',
    'is_approved',
    'submitted_at',
    'rejection_reason',
    'reviewed_by_admin_id',
    'reviewed_at',
    'availability_status',
    'slug',
])]
class Property extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'is_approved' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Property $property): void {
            if (! filled($property->slug)) {
                $baseSlug = Str::slug($property->title) ?: 'property';
                $property->slug = $baseSlug.'-'.Str::lower(Str::random(8));
            }
        });
    }

    /**
     * Get the owner of the property.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the administrator who last reviewed the property.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_admin_id');
    }

    /**
     * Get the photos attached to this property.
     *
     * @return HasMany<PropertyPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('sort_order');
    }

    /**
     * Get the amenities attached to this property.
     *
     * @return BelongsToMany<Amenity, $this>
     */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)->withTimestamps();
    }

    public function getApprovalStatusAttribute(): string
    {
        if ($this->is_approved) {
            return 'approved';
        }

        if ($this->submitted_at === null) {
            return 'draft';
        }

        return $this->reviewed_at === null ? 'pending' : 'rejected';
    }
}
