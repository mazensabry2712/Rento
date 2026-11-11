<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array for the requester booking list.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'property_id' => $this->property_id,
            'duration_months' => $this->duration_months,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'property' => $this->whenLoaded('property', function (): array {
                $property = $this->property;
                $coverPhoto = $property->photos->firstWhere('is_cover', true)
                    ?? $property->photos->first();

                return [
                    'id' => $property->id,
                    'code' => $property->code,
                    'title' => $property->title,
                    'district' => $property->district,
                    'monthly_price' => (float) $property->monthly_price,
                    'cover_photo' => $coverPhoto
                        ? route('api.v1.properties.photos.show', [$property->slug, $coverPhoto->id])
                        : null,
                    'owner' => [
                        'full_name' => $property->owner?->full_name,
                        'phone' => $this->status === 'approved'
                            ? $property->owner?->phone
                            : null,
                    ],
                ];
            }),
        ];
    }
}
