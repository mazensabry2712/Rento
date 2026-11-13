<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Enums\UserRole;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminBookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])],
            'role' => ['sometimes', Rule::in(['student', 'tenant', ...UserRole::propertyManagerValues()])],
            'search' => ['sometimes', 'string', 'max:255'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $bookings = Booking::query()
            ->with([
                'tenant:id,full_name,email,phone,role,governorate',
                'property:id,user_id,code,title,district,monthly_price,property_type,housing_type,status',
                'property.owner:id,full_name,phone',
            ])
            ->when(
                ($validated['status'] ?? 'all') !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(isset($validated['role']), function (Builder $query) use ($validated): void {
                $roles = $validated['role'] === 'owner'
                    ? UserRole::propertyManagerValues()
                    : [$validated['role']];

                $query->whereHas('tenant', fn (Builder $tenant) => $tenant->whereIn('role', $roles));
            })
            ->when(isset($validated['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $validated['to']))
            ->when(isset($validated['search']), function (Builder $query) use ($validated): void {
                $term = '%'.$validated['search'].'%';
                $query->where(function (Builder $search) use ($term): void {
                    $search->whereHas('tenant', fn (Builder $tenant) => $tenant
                        ->where('full_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term))
                        ->orWhereHas('property', fn (Builder $property) => $property
                            ->where('title', 'like', $term)
                            ->orWhere('district', 'like', $term)
                            ->orWhere('code', 'like', $term)
                            ->orWhereHas('owner', fn (Builder $owner) => $owner->where('full_name', 'like', $term)));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Booking $booking): array => $this->payload($booking));

        return response()->json([
            'success' => true,
            'data' => $bookings->items(),
            'links' => [
                'first' => $bookings->url(1),
                'last' => $bookings->url($bookings->lastPage()),
                'prev' => $bookings->previousPageUrl(),
                'next' => $bookings->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    public function show(int $booking): JsonResponse
    {
        $record = Booking::query()
            ->with([
                'tenant:id,full_name,email,phone,role,governorate',
                'property:id,user_id,code,title,district,monthly_price,property_type,housing_type,status',
                'property.owner:id,full_name,phone,email',
            ])
            ->findOrFail($booking);

        return response()->json([
            'success' => true,
            'data' => ['booking' => $this->payload($record)],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Booking $booking): array
    {
        $tenant = $booking->tenant;
        $property = $booking->property;
        $owner = $property?->owner;

        return [
            'id' => $booking->id,
            'status' => $booking->status,
            'notes' => $booking->notes,
            'created_at' => $booking->created_at,
            'requester' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->full_name,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'role' => $tenant->role?->value ?? $tenant->role,
                'governorate' => $tenant->governorate,
            ] : null,
            'property' => $property ? [
                'id' => $property->id,
                'code' => $property->code,
                'title' => $property->title,
                'district' => $property->district,
                'monthly_price' => $property->monthly_price,
                'property_type' => $property->property_type,
                'housing_type' => $property->housing_type,
                'status' => $property->status,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->full_name,
                'email' => $owner->email,
                'phone' => $owner->phone,
            ] : null,
        ];
    }
}
