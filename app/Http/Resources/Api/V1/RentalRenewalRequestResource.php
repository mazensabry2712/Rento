<?php

namespace App\Http\Resources\Api\V1;

use App\Models\RentalRenewalRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RentalRenewalRequest
 */
class RentalRenewalRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rental_id' => $this->rental_id,
            'status' => $this->status,
            'previous_ends_on' => $this->previous_ends_on?->toDateString(),
            'proposed_ends_on' => $this->proposed_ends_on?->toDateString(),
            'notes' => $this->notes,
            'response_notes' => $this->response_notes,
            'requested_by' => $this->whenLoaded('requestedBy', fn (): ?array => $this->requestedBy ? [
                'id' => $this->requestedBy->id,
                'full_name' => $this->requestedBy->full_name,
            ] : null),
            'responded_by' => $this->whenLoaded('respondedBy', fn (): ?array => $this->respondedBy ? [
                'id' => $this->respondedBy->id,
                'full_name' => $this->respondedBy->full_name,
            ] : null),
            'responded_at' => $this->responded_at,
            'withdrawn_at' => $this->withdrawn_at,
            'created_at' => $this->created_at,
        ];
    }
}
