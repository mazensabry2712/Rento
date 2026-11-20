<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\UserRole;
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
            'religion' => $this->when(
                $request->user()?->is($this->resource)
                    || $request->routeIs('api.v1.auth.register', 'api.v1.auth.login', 'api.v1.auth.google', 'api.v1.auth.google.complete'),
                $this->religion,
            ),
            'email' => $this->email,
            'phone' => $this->phone,
            'guardian_phone' => $this->when($request->user()?->is($this->resource), $this->guardian_phone),
            'secondary_phone' => $this->when($request->user()?->is($this->resource), $this->secondary_phone),
            'identity_verification_status' => $this->identity_verification_status,
            'avatar_url' => $this->avatar_path === null
                ? null
                : route('api.v1.users.avatar', $this->id),
            'role' => $this->role->value,
            'status' => $this->status,
            'blocked_reason' => $this->when(
                $this->status === 'blocked'
                    && ($request->user()?->is($this->resource)
                        || $request->user()?->role === UserRole::Admin),
                $this->blocked_reason,
            ),
            'last_login_at' => $this->last_login_at,
            'governorate' => EgyptLocationLabels::governorate($this->governorate),
            'governorate_value' => $this->governorate,
            'student_profile' => $this->whenLoaded('studentProfile', function () use ($request): ?array {
                if ($this->studentProfile === null) {
                    return null;
                }

                return [
                    'university' => $this->studentProfile->university,
                    'college' => $this->studentProfile->college,
                    'academic_year' => $this->studentProfile->academic_year,
                    ...($request->user()?->is($this->resource) ? ['smoking_status' => $this->studentProfile->smoking_status] : []),
                    'verification_status' => $this->studentProfile->verification_status,
                    'verified_at' => $this->studentProfile->verified_at,
                ];
            }),
            'created_at' => $this->created_at,
        ];
    }
}
