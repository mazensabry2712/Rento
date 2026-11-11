<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\UserRole;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'code' => $this->code,
            'title' => $this->title,
            'monthly_price' => (float) $this->monthly_price,
            'rooms_count' => $this->rooms_count,
            'bathrooms_count' => $this->bathrooms_count,
            'property_type' => $this->property_type,
            'district' => $this->district,
            'governorate' => $this->governorate,
            'city' => $this->city,
            'address_description' => $this->address_description,
            'notes' => $this->notes,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'capacity' => $this->capacity,
            'housing_type' => $this->housing_type,
            'status' => $this->status,
            'is_approved' => $this->is_approved,
            'approval_status' => $this->status,
            'availability_status' => $this->availability_status,
            'views_count' => (int) $this->views_count,
            'rating_summary' => $this->when(
                array_key_exists('rating_average', $this->resource->getAttributes()),
                fn (): array => [
                    'average' => round((float) ($this->rating_average ?? 0), 1),
                    'count' => (int) ($this->reviews_count ?? 0),
                ],
            ),
            'cancellation_reason' => $this->when(
                $this->status === 'cancelled',
                $this->cancellation_reason,
            ),
            'slug' => $this->slug,
            'owner' => $this->whenLoaded('owner', fn (): array => [
                'id' => $this->owner->id,
                'full_name' => $this->owner->full_name,
                'phone' => $this->owner->phone,
            ]),
            'photos' => $this->whenLoaded('photos', fn (): array => $this->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'category' => $photo->category,
                'url' => $this->photoUrl($request, $photo->id),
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

    private function photoUrl(Request $request, int $photoId): ?string
    {
        $user = $request->user();
        $role = $user?->role;

        if ($role instanceof UserRole) {
            $role = $role->value;
        }

        if ($role === UserRole::Owner->value && $user->id === $this->user_id) {
            return route('api.v1.owner.properties.photos.show', [$this->id, $photoId]);
        }

        if ($role === UserRole::Admin->value) {
            return route('api.v1.admin.properties.photos.show', [$this->id, $photoId]);
        }

        if ($this->is_approved) {
            return route('api.v1.properties.photos.show', [$this->slug, $photoId]);
        }

        return null;
    }
}
