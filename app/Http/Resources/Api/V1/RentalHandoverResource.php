<?php

namespace App\Http\Resources\Api\V1;

use App\Models\RentalHandover;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RentalHandover
 */
class RentalHandoverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rental_id' => $this->rental_id,
            'type' => $this->type,
            'status' => $this->status,
            'recorded_at' => $this->recorded_at,
            'checklist' => $this->checklist,
            'notes' => $this->notes,
            'confirmation_notes' => $this->confirmation_notes,
            'dispute_reason' => $this->dispute_reason,
            'confirmed_at' => $this->confirmed_at,
            'disputed_at' => $this->disputed_at,
            'submitted_by' => $this->whenLoaded('submittedBy', fn (): ?array => $this->submittedBy ? [
                'id' => $this->submittedBy->id,
                'full_name' => $this->submittedBy->full_name,
                'role' => $this->submittedBy->role?->value ?? $this->submittedBy->role,
            ] : null),
            'confirmed_by' => $this->whenLoaded('confirmedBy', fn (): ?array => $this->confirmedBy ? [
                'id' => $this->confirmedBy->id,
                'full_name' => $this->confirmedBy->full_name,
            ] : null),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($attachment): array => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => (int) $attachment->size_bytes,
                'checksum_sha256' => $attachment->checksum_sha256,
                'uploaded_by' => $attachment->uploadedBy?->full_name,
                'created_at' => $attachment->created_at,
            ])->values()),
        ];
    }
}
