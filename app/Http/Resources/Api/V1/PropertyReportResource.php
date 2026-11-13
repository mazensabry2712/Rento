<?php

namespace App\\Http\\Resources\\Api\\V1;

use App\\Models\\PropertyReport;
use App\\Support\\EgyptLocationLabels;
use Illuminate\\Http\\Request;
use Illuminate\\Http\\Resources\\Json\\JsonResource;

/**
 * @mixin PropertyReport
 *
 * This resource is only attached to admin routes. Reporter identity and contact
 * information must never be returned from public or owner-facing endpoints.
 */
class PropertyReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'property' => $this->whenLoaded('property', function (): ?array {
                if ($this->property === null) {
                    return null;
                }

                return [
                    'id' => $this->property->id,
                    'code' => $this->property->code,
                    'title' => $this->property->title,
                    'slug' => $this->property->slug,
                    'status' => $this->property->status,
                    ...EgyptLocationLabels::fields($this->property->governorate, $this->property->city),
                    'district' => $this->property->district,
                    'monthly_price' => (float) $this->property->monthly_price,
                    'owner' => $this->whenLoadedOwner(),
                ];
            }),
            'reporter' => $this->whenLoaded('reporter', fn (): ?array => $this->reporter === null ? null : [
                'id' => $this->reporter->id,
                'full_name' => $this->reporter->full_name,
                'role' => $this->reporter->role?->value ?? $this->reporter->role,
                'email' => $this->reporter->email,
                'phone' => $this->reporter->phone,
                'governorate' => EgyptLocationLabels::governorate($this->reporter->governorate),
            ]),
            'created_by_admin' => $this->whenLoaded('createdByAdmin', fn (): ?array => $this->createdByAdmin === null ? null : [
                'id' => $this->createdByAdmin->id,
                'full_name' => $this->createdByAdmin->full_name,
            ]),
            'reason' => $this->reason,
            'description' => $this->description,
            'status' => $this->status,
            'admin_note' => $this->admin_note,
            'resolved_by_admin' => $this->whenLoaded('resolvedByAdmin', fn (): ?array => $this->resolvedByAdmin === null ? null : [
                'id' => $this->resolvedByAdmin->id,
                'full_name' => $this->resolvedByAdmin->full_name,
            ]),
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function whenLoadedOwner(): ?array
    {
        if (! $this->property->relationLoaded('owner') || $this->property->owner === null) {
            return null;
        }

        return [
            'id' => $this->property->owner->id,
            'full_name' => $this->property->owner->full_name,
            'phone' => $this->property->owner->phone,
        ];
    }
}
