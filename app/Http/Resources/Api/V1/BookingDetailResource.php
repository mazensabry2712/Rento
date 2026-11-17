<?php

namespace App\Http\Resources\Api\V1;

use App\Support\EgyptLocationLabels;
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

        $data['room'] = $this->room === null ? null : [
            'id' => $this->room->id,
            'name' => $this->room->name,
            'pricing_unit' => $this->room->pricing_unit,
            'monthly_price' => (float) $this->room->monthly_price,
            'beds_count' => (int) $this->beds_count,
            'photos' => $this->room->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'room_id' => $photo->room_id,
                'space_label' => $photo->space_label,
                'url' => route('api.v1.properties.photos.show', [$this->property->slug, $photo->id]),
            ])->values()->all(),
        ];

        $data['property'] = array_merge($data['property'], [
            'rooms_count' => $property->rooms_count,
            'bathrooms_count' => $property->bathrooms_count,
            'property_type' => $property->property_type,
            'notes' => $property->notes,
            ...EgyptLocationLabels::fields($property->governorate, $property->city),
            'address_description' => $this->status === 'approved' ? $property->address_description : null,
            'latitude' => $this->status === 'approved' && $property->latitude !== null ? (float) $property->latitude : null,
            'longitude' => $this->status === 'approved' && $property->longitude !== null ? (float) $property->longitude : null,
            'location_visible' => $this->status === 'approved',
            'capacity' => $property->capacity,
            'housing_type' => $property->housing_type,
            'status' => $property->status,
            'is_approved' => $property->is_approved,
            'availability_status' => $property->availability_status,
            'slug' => $property->slug,
            'photos' => $property->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'room_id' => $photo->room_id,
                'space_label' => $photo->space_label,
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
