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
class CompanyBookingResource extends JsonResource
{
    /**
     * Keep the company booking payload aligned with the owner payload while
     * requiring an explicit capability before exposing a tenant phone number.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tenant = $this->tenant;
        $property = $this->property;
        $role = $tenant?->role;
        $roleValue = $role?->value ?? $role;
        $actor = $request->user();

        $isPlatformSuperAdmin = $request->attributes->get('companyWorkspaceIsPlatformSuperAdmin') === true;
        $canViewTenantContact = $actor !== null && (
            $isPlatformSuperAdmin
            || $actor->can('company.bookings.view_tenant_contact')
        );

        return [
            'id' => $this->id,
            'status' => $this->status,
            'booking_mode' => $this->booking_mode,
            'beds' => $this->beds->map(fn ($bed): array => [
                'id' => $bed->id,
                'bed_number' => (int) $bed->bed_number,
            ])->values()->all(),
            'room' => $this->room ? [
                'id' => $this->room->id,
                'room_number' => (int) $this->room->room_number,
                'name' => $this->room->name,
                'pricing_unit' => $this->room->pricing_unit,
                'monthly_price' => (float) $this->room->monthly_price,
                'beds_count' => (int) $this->beds_count,
            ] : null,
            'rent' => $this->rent_snapshot,
            'created_at' => $this->created_at,
            'notes' => $this->notes,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'phone' => $canViewTenantContact ? $tenant->phone : null,
                'secondary_phone' => $canViewTenantContact ? $tenant->secondary_phone : null,
                'role' => $roleValue,
                'gender' => $tenant->gender,
                'religion' => $tenant->religion,
                'governorate' => EgyptLocationLabels::governorate($tenant->governorate),
                'governorate_value' => $tenant->governorate,
                ...($roleValue === 'student' ? [
                    'university' => $tenant->studentProfile?->university,
                    'college' => $tenant->studentProfile?->college,
                    'academic_year' => $tenant->studentProfile?->academic_year,
                ] : []),
            ] : null,
            'property' => $property ? [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
                ...EgyptLocationLabels::fields($property->governorate, $property->city),
                'address_description' => $property->address_description,
                'latitude' => $property->latitude === null ? null : (float) $property->latitude,
                'longitude' => $property->longitude === null ? null : (float) $property->longitude,
                'location_visible' => true,
                'deposit' => PropertyDeposit::normalizeSnapshot($this->deposit_snapshot),
            ] : null,
        ];
    }
}
