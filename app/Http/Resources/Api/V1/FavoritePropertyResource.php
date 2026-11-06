<?php

namespace App\\Http\\Resources\\Api\\V1;

use Illuminate\\Http\\Request;

/**
 * Favorite-list property response.
 *
 * Keeps the standard property fields while exposing only the owner's
 * display name and phone number in this endpoint.
 */
class FavoritePropertyResource extends PropertyResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        if (is_array($data['owner'] ?? null)) {
            $data['owner'] = [
                'full_name' => $data['owner']['full_name'] ?? null,
                'phone' => $data['owner']['phone'] ?? null,
            ];
        }

        return $data;
    }
}
