<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Property
 */
class PropertyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'monthly_price' => (float) $this->monthly_price,
            'rooms_count' => $this->rooms_count,
            'bathrooms_count' => $this->bathrooms_count,
            'property_type' => $this->property_type,
            'district' => $this->district,
            'notes' => $this->notes,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'capacity' => $this->capacity,
            'housing_type' => $this->housing_type,
            'is_approved' => $this->is_approved,
            'approval_status' => $this->approval_status,
            'availability_status' => $this->availability_status,
            'rejection_reason' => $this->when(
                $this->approval_status === 'rejected',
                $this->rejection_reason,
            ),
            'slug' => $this->slug,
            'owner' => $this->whenLoaded('owner', fn (): array => [
                'id' => $this->owner->id,
                'full_name' => $this->owner->full_name,
                'email' => $this->owner->email,
                'phone' => $this->owner->phone,
            ]),
            'photos' => $this->whenLoaded('photos', fn (): array => $this->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'url' => Storage::disk($photo->disk)->url($photo->storage_path),
                'sort_order' => $photo->sort_order,
                'is_cover' => $photo->is_cover,
            ])->all()),
            'amenities' => $this->whenLoaded('amenities', fn (): array => $this->amenities->map(fn ($amenity): array => [
                'id' => $amenity->id,
                'name_ar' => $amenity->name_ar,
                'name_en' => $amenity->name_en,
                'icon' => $amenity->icon,
            ])->all()),
            'created_at' => $this->created_at,
            'submitted_at' => $this->submitted_at,
            'reviewed_at' => $this->reviewed_at,
        ];
    }
}
