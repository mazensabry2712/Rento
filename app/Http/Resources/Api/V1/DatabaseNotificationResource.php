<?php

namespace App\Http\Resources\Api\V1;

use App\Support\RentoBrand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class DatabaseNotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = RentoBrand::values(is_array($this->data) ? $this->data : []);

        return [
            'id' => $this->id,
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'type' => $data['type'] ?? $this->type,
            'is_read' => $this->read_at !== null,
            'created_at' => $this->created_at,
            'data' => $data,
        ];
    }
}
