<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ViewingAppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'property' => [
                'id' => $this->property?->id,
                'code' => $this->property?->code,
                'title' => $this->property?->title,
                'governorate' => $this->property?->governorate,
                'city' => $this->property?->city,
                'district' => $this->property?->district,
            ],
            'slot' => new ViewingSlotResource($this->whenLoaded('slot')),
            'requester' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester?->id,
                'full_name' => $this->requester?->full_name,
                'role' => $this->requester?->role?->value ?? $this->requester?->role,
                'religion' => $this->requester?->religion,
                'governorate' => $this->requester?->governorate,
            ]),
            'status' => $this->status,
            'notes' => $this->notes,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'reschedule_requests' => $this->whenLoaded('rescheduleRequests', fn () =>
                ViewingAppointmentRescheduleResource::collection($this->rescheduleRequests),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
