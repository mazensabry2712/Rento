<?php

namespace App\\Http\\Resources\\Api\\V1;

use Illuminate\\Http\\Request;
use Illuminate\\Http\\Resources\\Json\\JsonResource;

class AmenityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'icon' => $this->icon,
            'is_active' => $this->is_active,
            'properties_count' => $this->whenCounted('properties'),
        ];
    }
}
