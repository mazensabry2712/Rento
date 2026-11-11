<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;

/**
 * Detailed requester view. Kept separate so list responses remain compact.
 */
class BookingDetailResource extends BookingResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);
        $property = $this->property;

        $data['property'] = array_merge($data['property'], [
            'rooms_count' => $property->rooms_count,
            'bathrooms_count' => $property->bathrooms_count,
            'property_type' => $property->property_type,
            'notes' => $property->notes,
            'latitude' => $property->latitude === null ? null : (float) $property->latitude,
            'longitude' => $property->longitude === null ? null : (float) $property->longitude,
            'capacity' => $property->capacity,
            'housing_type' => $property->housing_type,
            'status' => $property->status,
            'is_approved' => $property->is_approved,
            'availability_status' => $property->availability_status,
            'slug' => $property->slug,
            'photos' => $property->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'url' => route('api.v1.properties.photos.show', [$property->slug, $photo->id]),
                'sort_order' => $photo->sort_order,
                'is_cover' => $photo->is_cover,
            ])->values()->all(),
            'amenities' => $property->amenities->map(fn ($amenity): array => [
                'id' => $amenity->id,
                'name_ar' => $amenity->name_ar,
                'name_en' => $amenity->name_en,
                'icon' => $amenity->icon,
            ])->values()->all(),
            'owner' => [
                'full_name' => $property->owner?->full_name,
                'phone' => $this->status === 'approved'
                    ? $property->owner?->phone
                    : null,
            ],
        ]);

        return $data;
    }
}
