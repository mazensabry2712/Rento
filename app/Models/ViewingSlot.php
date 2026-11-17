<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'property_id',
    'created_by_user_id',
    'starts_at',
    'ends_at',
    'status',
])]
class ViewingSlot extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<ViewingAppointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(ViewingAppointment::class);
    }

    /** @return HasMany<ViewingAppointmentReschedule, $this> */
    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(ViewingAppointmentReschedule::class, 'requested_slot_id');
    }
}
