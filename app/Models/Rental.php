<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'booking_id',
    'property_id',
    'tenant_id',
    'created_by_user_id',
    'status',
    'starts_on',
    'ends_on',
    'rent_snapshot',
    'deposit_snapshot',
    'notes',
    'confirmed_at',
    'declined_at',
    'cancelled_at',
    'checked_in_at',
    'checked_out_at',
])]
class Rental extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'rent_snapshot' => 'array',
            'deposit_snapshot' => 'array',
            'confirmed_at' => 'datetime',
            'declined_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<RentalHandover, $this> */
    public function handovers(): HasMany
    {
        return $this->hasMany(RentalHandover::class);
    }

    /** @return HasMany<RentalCancellationRequest, $this> */
    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(RentalCancellationRequest::class);
    }

    /** @return HasMany<RentalRenewalRequest, $this> */
    public function renewalRequests(): HasMany
    {
        return $this->hasMany(RentalRenewalRequest::class);
    }
}
