<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'viewing_appointment_id',
    'requested_slot_id',
    'requested_by_user_id',
    'status',
    'notes',
    'decided_by_user_id',
    'decided_at',
])]
class ViewingAppointmentReschedule extends Model
{
    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<ViewingAppointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(ViewingAppointment::class, 'viewing_appointment_id');
    }

    /** @return BelongsTo<ViewingSlot, $this> */
    public function requestedSlot(): BelongsTo
    {
        return $this->belongsTo(ViewingSlot::class, 'requested_slot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
