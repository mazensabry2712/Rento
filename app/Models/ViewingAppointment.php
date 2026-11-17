<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'viewing_slot_id',
    'property_id',
    'requester_id',
    'status',
    'notes',
    'decided_by_user_id',
    'decided_at',
    'cancelled_by_user_id',
    'cancelled_at',
    'completed_at',
])]
class ViewingAppointment extends Model
{
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ViewingSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(ViewingSlot::class, 'viewing_slot_id');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /** @return HasMany<ViewingAppointmentReschedule, $this> */
    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(ViewingAppointmentReschedule::class);
    }
}
