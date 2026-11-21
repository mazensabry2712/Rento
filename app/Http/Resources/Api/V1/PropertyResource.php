<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Property;
use App\Models\User;
use App\Support\EgyptLocationLabels;
use App\Support\PropertyDeposit;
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
        $viewer = $this->viewer($request);
        $locationVisible = $this->canViewPrivateLocation($request);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'monthly_price' => $this->monthly_price === null ? null : (float) $this->monthly_price,
            'has_elevator' => $this->has_elevator,
            'floor_number' => $this->floor_number,
            'floor_label' => $this->floorLabel(),
            'deposit' => PropertyDeposit::snapshot($this->resource),
            'rooms_count' => $this->rooms_count,
            'air_conditioning' => $this->resource->relationLoaded('rooms') && $this->rooms->contains(
                fn ($room): bool => (bool) $room->is_active,
            )
                ? ($this->rooms->contains(
                    fn ($room): bool => (bool) $room->is_active && (bool) $room->has_ac,
                ) ? 'air_conditioned' : 'normal')
                : $this->air_conditioning,
            'bathrooms_count' => $this->bathrooms_count,
            'property_type' => $this->property_type,
            'district' => $this->district,
            ...EgyptLocationLabels::fields($this->governorate, $this->city),
            'address_description' => $locationVisible ? $this->address_description : null,
            'notes' => $this->notes,
            'latitude' => $locationVisible && $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $locationVisible && $this->longitude !== null ? (float) $this->longitude : null,
            'location_visible' => $locationVisible,
            'capacity' => $this->capacity,
            'available_spots' => $this->when(
                $this->capacity !== null
                    || ($this->resource->relationLoaded('rooms') && $this->rooms->isNotEmpty()),
                fn (): int => $this->resource->relationLoaded('rooms') && $this->rooms->isNotEmpty()
                    ? max(0, (int) $this->rooms->where('is_active', true)->sum('beds_count')
                        - (int) $this->rooms->where('is_active', true)->sum('approved_booked_beds_count'))
                    : max(0, (int) $this->capacity - (int) ($this->approved_booked_beds_count ?? 0)),
            ),
            'housing_type' => $this->housing_type,
            'status' => $this->status,
            'is_approved' => $this->is_approved,
            'approval_status' => $this->status,
            'availability_status' => $this->availability_status,
            'is_hidden' => (bool) $this->is_hidden,
            'views_count' => (int) $this->views_count,
            'rating_summary' => $this->when(
                array_key_exists('rating_average', $this->resource->getAttributes()),
                fn (): array => [
                    'average' => round((float) ($this->rating_average ?? 0), 1),
                    'count' => (int) ($this->reviews_count ?? 0),
                ],
            ),
            'rejection_reason' => $this->when(
                $this->status === 'cancelled',
                $this->cancellation_reason ?? $this->rejection_reason,
            ),
            'cancellation_reason' => $this->when(
                $this->status === 'cancelled',
                $this->cancellation_reason ?? $this->rejection_reason,
            ),
            'slug' => $this->slug,
            'company' => $this->whenLoaded('company', function () use ($request): ?array {
                $company = $this->company;

                if ($company === null) {
                    return null;
                }

                $data = [
                    'id' => $company->id,
                    'name' => $company->name,
                ];

                if ($this->canViewPrivateContact($request)) {
                    $data['contact_phone'] = $company->contact_phone;
                }

                return $data;
            }),
            'owner' => $this->whenLoaded('owner', function () use ($request, $viewer): array {
                $company = $this->resource->relationLoaded('company')
                    ? $this->company
                    : null;
                $displayName = $company?->name ?? $this->owner->full_name;

                // Public visitors and unrelated authenticated accounts see only the display name.
                // Favorites retain the approved product decision to show owner name and phone.
                if (! $this->canViewPrivateContact($request) || ! ($viewer instanceof User)) {
                    return [
                        'full_name' => $displayName,
                    ];
                }

                return [
                    'id' => $this->owner->id,
                    'full_name' => $displayName,
                    'phone' => $company !== null ? $company->contact_phone : $this->owner->phone,
                ];
            }),
            'photos' => $this->whenLoaded('photos', function () use ($request, $viewer): array {
                $photos = $this->photos;
                $role = $viewer?->role;
                $roleValue = $role instanceof UserRole ? $role->value : $role;
                $workspace = $request->attributes->get('companyWorkspace');
                $canManageCompanyRoomMedia = $viewer instanceof User
                    && $roleValue === UserRole::Business->value
                    && $workspace instanceof Company
                    && (int) $workspace->id === (int) $this->company_id
                    && (
                        $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true
                        || $viewer->can('company.properties.view')
                    );

                $canManageRoomMedia = $viewer instanceof User && (
                    $roleValue === UserRole::Admin->value
                    || $canManageCompanyRoomMedia
                    || (in_array($roleValue, [UserRole::Owner->value, UserRole::Broker->value], true)
                        && (int) $viewer->id === (int) $this->user_id)
                );

                if (! $canManageRoomMedia && $this->resource->relationLoaded('rooms')) {
                    $activeRoomIds = $this->rooms
                        ->where('is_active', true)
                        ->modelKeys();

                    $photos = $photos->filter(
                        fn ($photo): bool => $photo->room_id === null
                            || in_array((int) $photo->room_id, $activeRoomIds, true),
                    );
                }

                return $photos->map(fn ($photo): array => [
                    'id' => $photo->id,
                    'category' => $photo->category,
                    'room_id' => $photo->room_id,
                    'space_label' => $photo->space_label,
                    'url' => $this->photoUrl($request, $photo->id),
                    'sort_order' => $photo->sort_order,
                    'is_cover' => $photo->is_cover,
                ])->values()->all();
            }),
            'rooms' => $this->whenLoaded('rooms', fn (): array => $this->rooms->where('is_active', true)->map(function ($room) use ($request): array {
                $occupiedBeds = (int) ($room->approved_booked_beds_count ?? 0);
                $reservedBeds = (int) ($room->reserved_booked_beds_count ?? 0);

                $bedPrice = $room->pricing_unit === 'bed' ? (float) $room->monthly_price : null;
                $wholeRoomBasePrice = $bedPrice !== null
                    ? round($bedPrice * (int) $room->beds_count, 2)
                    : (float) $room->monthly_price;
                $wholeRoomDiscountPercent = $bedPrice !== null ? (float) $room->whole_room_discount_percent : 0.0;
                $wholeRoomDiscountAmount = round($wholeRoomBasePrice * $wholeRoomDiscountPercent / 100, 2);

                return [
                    'id' => $room->id,
                    'room_number' => (int) $room->room_number,
                    'name' => $room->name,
                    'monthly_price' => (float) $room->monthly_price,
                    'pricing_unit' => $room->pricing_unit,
                    'bed_price' => $bedPrice,
                    'whole_room' => [
                        'base_price' => $wholeRoomBasePrice,
                        'discount_percent' => $wholeRoomDiscountPercent,
                        'discount_amount' => $wholeRoomDiscountAmount,
                        'final_price' => round($wholeRoomBasePrice - $wholeRoomDiscountAmount, 2),
                    ],
                    'deposit' => [
                        'per_bed_amount' => $room->deposit_per_bed_amount === null ? null : (float) $room->deposit_per_bed_amount,
                        'currency' => 'EGP',
                        'terms' => $room->deposit_per_bed_terms,
                        'is_configured' => $room->deposit_per_bed_amount !== null || filled($room->deposit_per_bed_terms),
                    ],
                    'beds_count' => (int) $room->beds_count,
                    'beds' => $room->beds->map(fn ($bed): array => [
                        'id' => $bed->id,
                        'bed_number' => (int) $bed->bed_number,
                        'status' => (bool) $bed->is_reserved ? 'reserved' : 'available',
                        'is_available' => ! (bool) $bed->is_reserved,
                    ])->values()->all(),
                    'occupied_beds' => $occupiedBeds,
                    'reserved_beds' => $reservedBeds,
                    'available_beds' => max(0, (int) $room->beds_count - $reservedBeds),
                    'has_window' => $room->has_window,
                    'has_balcony' => $room->has_balcony,
                    'has_ac' => $room->has_ac,
                    'has_fan' => $room->has_fan,
                    'has_private_bathroom' => $room->has_private_bathroom,
                    'has_desk' => $room->has_desk,
                    'has_wardrobe' => $room->has_wardrobe,
                    'is_active' => $room->is_active,
                    'notes' => $room->notes,
                    'photos' => $room->relationLoaded('photos') ? $room->photos->map(fn ($photo): array => [
                        'id' => $photo->id,
                        'category' => $photo->category,
                        'space_label' => $photo->space_label,
                        'url' => $this->photoUrl($request, $photo->id),
                    ])->values()->all() : [],
                ];
            })->values()->all()),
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

    private function viewer(Request $request): ?User
    {
        $user = $request->user('sanctum') ?? $request->user();

        return $user instanceof User ? $user : null;
    }

    private function floorLabel(): ?string
    {
        if ($this->floor_number === null) {
            return null;
        }

        return match ((int) $this->floor_number) {
            -2 => 'بدروم ثاني',
            -1 => 'بدروم',
            0 => 'أرضي',
            1 => 'أول علوي',
            2 => 'تاني علوي',
            3 => 'تالت علوي',
            4 => 'رابع علوي',
            5 => 'خامس علوي',
            6 => 'سادس علوي',
            7 => 'سابع علوي',
            8 => 'ثامن علوي',
            9 => 'تاسع علوي',
            10 => 'عاشر علوي',
            default => ((int) $this->floor_number).' علوي',
        };
    }

    private function canViewPrivateContact(Request $request): bool
    {
        if ($request->routeIs('api.v1.properties.search')) {
            return false;
        }

        if ($request->routeIs('api.v1.favorites.index')) {
            return true;
        }

        $user = $this->viewer($request);

        if ($user === null) {
            return false;
        }

        $role = $user->role instanceof UserRole
            ? $user->role->value
            : (string) $user->role;

        if ($role === UserRole::Admin->value) {
            return true;
        }

        $workspace = $request->attributes->get('companyWorkspace');

        if ($role === UserRole::Business->value
            && $workspace instanceof Company
            && (int) $workspace->id === (int) $this->company_id) {
            return $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true
                || $user->can('company.properties.view');
        }

        if (in_array($role, [UserRole::Owner->value, UserRole::Broker->value], true)
            && (int) $this->user_id === (int) $user->id) {
            return true;
        }

        if (array_key_exists('viewer_has_approved_booking', $this->resource->getAttributes())) {
            return (bool) $this->viewer_has_approved_booking;
        }

        return $this->resource->bookings()
            ->where('tenant_id', $user->id)
            ->where('status', 'approved')
            ->exists();
    }

    private function canViewPrivateLocation(Request $request): bool
    {
        $user = $this->viewer($request);

        if ($user === null) {
            return false;
        }

        $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;

        if ($role === UserRole::Admin->value) {
            return true;
        }

        $workspace = $request->attributes->get('companyWorkspace');

        if ($role === UserRole::Business->value
            && $workspace instanceof Company
            && (int) $workspace->id === (int) $this->company_id) {
            return $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true
                || $user->can('company.properties.view');
        }

        if (in_array($role, [UserRole::Owner->value, UserRole::Broker->value], true)
            && (int) $this->user_id === (int) $user->id) {
            return true;
        }

        if (array_key_exists('viewer_has_approved_booking', $this->resource->getAttributes())) {
            return (bool) $this->viewer_has_approved_booking;
        }

        return $this->resource->bookings()
            ->where('tenant_id', $user->id)
            ->where('status', 'approved')
            ->exists();
    }

    private function photoUrl(Request $request, int $photoId): ?string
    {
        $user = $this->viewer($request);
        $role = $user?->role;

        if ($role instanceof UserRole) {
            $role = $role->value;
        }

        if (in_array($role, [UserRole::Owner->value, UserRole::Broker->value], true) && $user->id === $this->user_id) {
            return route('api.v1.owner.properties.photos.show', [$this->id, $photoId]);
        }

        $workspace = $request->attributes->get('companyWorkspace');

        if ($role === UserRole::Business->value
            && $workspace instanceof Company
            && $this->resource->relationLoaded('company')
            && $this->company !== null
            && (int) $workspace->id === (int) $this->company->id
            && (
                $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true
                || $user->can('company.properties.view')
            )) {
            return route('api.v1.company.workspaces.properties.photos.show', [
                $this->company->slug,
                $this->id,
                $photoId,
            ]);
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
