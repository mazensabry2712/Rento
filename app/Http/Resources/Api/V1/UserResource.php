<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use App\Support\EgyptLocationLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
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
            'full_name' => $this->full_name,
            'gender' => $this->gender,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_path === null
                ? null
                : route('api.v1.users.avatar', $this->id),
            'role' => $this->role->value,
            'status' => $this->status,
            'last_login_at' => $this->last_login_at,
            'governorate' => EgyptLocationLabels::governorate($this->governorate),
            'governorate_value' => $this->governorate,
            'student_profile' => $this->whenLoaded('studentProfile', function (): ?array {
                if ($this->studentProfile === null) {
                    return null;
                }

                return [
                    'college' => $this->studentProfile->college,
                    'verification_status' => $this->studentProfile->verification_status,
                    'verified_at' => $this->studentProfile->verified_at,
                ];
            }),
            'created_at' => $this->created_at,
        ];
    }
}
