<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Rental;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Rental
 */
class RentalResource extends JsonResource
{
    /**
     * Keep the rental contract snapshot visible to its two parties and Admin.
     * Contact numbers and private identity/profile fields are intentionally omitted.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tenant = $this->tenant;
        $property = $this->property;
        $owner = $property?->owner;
        $role = $tenant?->role;

        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'status' => $this->status,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'confirmed_at' => $this->confirmed_at,
            'checked_in_at' => $this->checked_in_at,
            'checked_out_at' => $this->checked_out_at,
            'declined_at' => $this->declined_at,
            'cancelled_at' => $this->cancelled_at,
            'rent' => $this->rent_snapshot,
            'deposit' => $this->deposit_snapshot,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'handovers' => RentalHandoverResource::collection($this->whenLoaded('handovers')),
            'cancellation_requests' => RentalCancellationRequestResource::collection($this->whenLoaded('cancellationRequests')),
            'renewal_requests' => RentalRenewalRequestResource::collection($this->whenLoaded('renewalRequests')),
            'property' => $property ? [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
                'governorate' => $property->governorate,
                'city' => $property->city,
                'district' => $property->district,
            ] : null,
            'room' => $this->whenLoaded('booking', function (): ?array {
                $room = $this->booking?->room;

                return $room ? [
                    'id' => $room->id,
                    'name' => $room->name,
                    'beds_count' => (int) ($this->booking?->beds_count ?? 1),
                ] : null;
            }),
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'role' => $role?->value ?? $role,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'full_name' => $owner->full_name,
            ] : null,
        ];
    }
}
