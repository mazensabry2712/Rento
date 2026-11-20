<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Booking;
use App\Support\EgyptLocationLabels;
use App\Support\PropertyDeposit;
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
            'booking_mode' => $this->booking_mode,
            'beds' => $this->whenLoaded('beds', fn (): array => $this->beds->map(fn ($bed): array => [
                'id' => $bed->id,
                'bed_number' => (int) $bed->bed_number,
            ])->values()->all()),
            'property_id' => $this->property_id,
            'notes' => $this->notes,
            'room' => $this->whenLoaded('room', fn (): ?array => $this->room ? [
                'id' => $this->room->id,
                'room_number' => (int) $this->room->room_number,
                'name' => $this->room->name,
                'pricing_unit' => $this->room->pricing_unit,
                'beds_count' => (int) $this->beds_count,
            ] : null),
            'rent' => $this->rent_snapshot,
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
                    ...EgyptLocationLabels::fields($property->governorate, $property->city),
                    'address_description' => $this->status === 'approved' ? $property->address_description : null,
                    'latitude' => $this->status === 'approved' && $property->latitude !== null ? (float) $property->latitude : null,
                    'longitude' => $this->status === 'approved' && $property->longitude !== null ? (float) $property->longitude : null,
                    'location_visible' => $this->status === 'approved',
                    'monthly_price' => (float) $property->monthly_price,
                    'deposit' => PropertyDeposit::normalizeSnapshot($this->deposit_snapshot),
                    'cover_photo' => $coverPhoto
                        ? route('api.v1.properties.photos.show', [$property->slug, $coverPhoto->id])
                        : null,
                    'owner' => [
                        'full_name' => $property->owner?->full_name,
                        'phone' => $this->status === 'approved'
                            ? $property->owner?->phone
                            : null,
                        'secondary_phone' => $this->status === 'approved'
                            ? $property->owner?->secondary_phone
                            : null,
                    ],
                ];
            }),
        ];
    }
}
