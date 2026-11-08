<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
class OwnerBookingResource extends JsonResource
{
    /**
     * Transform the resource into an array for the property owner.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tenant = $this->tenant;
        $property = $this->property;
        $role = $tenant?->role;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'duration_months' => $this->duration_months,
            'notes' => $this->notes,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'phone' => $tenant->phone,
                'role' => $role?->value ?? $role,
                'governorate' => $tenant->governorate,
            ] : null,
            'property' => $property ? [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
            ] : null,
        ];
    }
}
