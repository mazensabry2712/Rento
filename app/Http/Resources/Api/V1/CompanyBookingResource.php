<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Booking;
use App\Services\Workspaces\PermissionTeamContext;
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

        $canViewTenantContact = $actor !== null && (
            app(PermissionTeamContext::class)->isPlatformSuperAdmin($actor)
            || $actor->can('company.bookings.view_tenant_contact')
            || $actor->hasRole('company_manager')
        );

        return [
            'id' => $this->id,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'notes' => $this->notes,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'phone' => $canViewTenantContact ? $tenant->phone : null,
                'role' => $roleValue,
                'gender' => $tenant->gender,
                'governorate' => EgyptLocationLabels::governorate($tenant->governorate),
                'governorate_value' => $tenant->governorate,
                ...($roleValue === 'student' ? [
                    'college' => $tenant->studentProfile?->college,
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
