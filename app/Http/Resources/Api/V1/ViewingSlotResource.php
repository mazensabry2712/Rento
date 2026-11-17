<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ViewingSlotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $activeAppointments = (int) ($this->active_appointments_count ?? 0);
        $pendingReschedules = (int) ($this->pending_reschedules_count ?? 0);

        return [
            'id' => $this->id,
            'property_id' => $this->property_id,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'status' => $this->status,
            'is_available' => $this->status === 'open'
                && $activeAppointments === 0
                && $pendingReschedules === 0,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
