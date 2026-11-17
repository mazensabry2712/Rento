<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OwnerDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $owner = $request->user();
        $properties = $owner->properties()->whereNull('company_id')->with('rooms')->get();

        $capacity = 0;
        $occupied = 0;

        foreach ($properties as $property) {
            if ($property->rooms->isNotEmpty()) {
                $activeRooms = $property->rooms->where('is_active', true);
                $roomCapacity = (int) $activeRooms->sum('beds_count');
                $activeRoomIds = $activeRooms->modelKeys();

                $capacity += $roomCapacity;
                if ($activeRoomIds !== []) {
                    $occupied += (int) $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereIn('room_id', $activeRoomIds)
                        ->sum('beds_count');
                }

                continue;
            }

            $legacyCapacity = $property->capacity !== null
                ? (int) $property->capacity
                : ($property->property_type === 'tenant' ? 1 : 0);

            $capacity += $legacyCapacity;
            $occupied += (int) $property->bookings()
                ->where('status', 'approved')
                ->whereNull('occupancy_released_at')
                ->whereNull('room_id')
                ->sum('beds_count');
        }

        $pendingBookings = Booking::query()
            ->where('status', 'pending')
            ->whereHas('property', fn (Builder $query) => $query->where('user_id', $owner->id)->whereNull('company_id'))
            ->count();

        $uniqueStudentUsers = Booking::query()
            ->where('status', 'approved')
            ->whereHas('property', fn (Builder $query) => $query->where('user_id', $owner->id)->whereNull('company_id'))
            ->whereHas('tenant', fn (Builder $query) => $query->where('role', 'student'))
            ->distinct('tenant_id')
            ->count('tenant_id');

        return response()->json([
            'success' => true,
            'data' => [
                'tabs' => ['my_listings', 'statistics'],
                'statistics' => [
                    'properties_count' => $properties->count(),
                    'pending_booking_requests_count' => $pendingBookings,
                    'students_with_approved_bookings_count' => $uniqueStudentUsers,
                    'occupied_beds_or_units' => min($occupied, $capacity),
                    'total_beds_or_units' => $capacity,
                    'occupancy_percentage' => $capacity > 0
                        ? round(min(100, ($occupied / $capacity) * 100), 2)
                        : 0,
                ],
                'filter_counts' => [
                    'all' => $properties->count(),
                    'student_housing' => $properties->where('property_type', 'student')->count(),
                    'hidden' => $properties->filter(fn ($property): bool => $property->is_hidden || $property->availability_status === 'rented')->count(),
                    'pending_review' => $properties->filter(fn ($property): bool => $property->status === 'pending' && $property->submitted_at !== null)->count(),
                    'rejected' => $properties->where('status', 'cancelled')->count(),
                ],
                'filters' => [
                    ['value' => 'all', 'label' => 'كل العقارات'],
                    ['value' => 'student_housing', 'label' => 'سكن الطلبة'],
                    ['value' => 'hidden', 'label' => 'المخفية / المحجوزة بالكامل'],
                    ['value' => 'pending_review', 'label' => 'قيد المراجعة'],
                    ['value' => 'rejected', 'label' => 'المرفوضة'],
                ],
            ],
        ]);
    }

    public function properties(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filter' => ['sometimes', Rule::in(['all', 'student_housing', 'hidden', 'pending_review', 'rejected'])],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        $filter = $validated['filter'] ?? 'all';

        $properties = Property::query()
            ->where('user_id', $request->user()->id)->whereNull('company_id')
            ->when($filter === 'student_housing', fn (Builder $query) => $query->where('property_type', 'student'))
            ->when($filter === 'hidden', fn (Builder $query) => $query->where(fn (Builder $hidden) => $hidden
                ->where('is_hidden', true)
                ->orWhere('availability_status', 'rented')))
            ->when($filter === 'pending_review', fn (Builder $query) => $query
                ->where('status', 'pending')->whereNotNull('submitted_at'))
            ->when($filter === 'rejected', fn (Builder $query) => $query->where('status', 'cancelled'))
            ->with(['owner', 'company', 'photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->latest()
            ->paginate($validated['per_page'] ?? 20)
            ->withQueryString();

        return PropertyResource::collection($properties)
            ->additional(['success' => true, 'active_filter' => $filter])
            ->response();
    }
}
