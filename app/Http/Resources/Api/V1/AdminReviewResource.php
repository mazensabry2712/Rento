<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Review
 */
class AdminReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at,
            'reviewed_at' => $this->reviewed_at,
            'reviewer' => $this->whenLoaded('reviewer', fn (): ?array => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'full_name' => $this->reviewer->full_name,
                'email' => $this->reviewer->email,
                'role' => $this->reviewer->role?->value ?? $this->reviewer->role,
            ] : null),
            'property' => $this->whenLoaded('property', fn (): ?array => $this->property ? [
                'id' => $this->property->id,
                'code' => $this->property->code,
                'title' => $this->property->title,
                'slug' => $this->property->slug,
            ] : null),
            'booking' => $this->whenLoaded('booking', fn (): ?array => $this->booking ? [
                'id' => $this->booking->id,
                'status' => $this->booking->status,
            ] : null),
            'moderator' => $this->whenLoaded('moderator', fn (): ?array => $this->moderator ? [
                'id' => $this->moderator->id,
                'full_name' => $this->moderator->full_name,
            ] : null),
        ];
    }
}
