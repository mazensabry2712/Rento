<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\OwnerBookingResource;
use App\Models\Booking;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OwnerBookingController extends Controller
{
    /**
     * List booking requests for properties owned by the current user.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
            'property_id' => ['sometimes', 'integer'],
        ]);

        $bookings = Booking::query()
            ->whereHas('property', fn (Builder $query) => $query->where('user_id', $request->user()->id)->whereNull('company_id'))
            ->when(
                isset($validated['status']),
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->when(
                isset($validated['property_id']),
                fn (Builder $query) => $query->where('property_id', $validated['property_id']),
            )
            ->with(['tenant.studentProfile', 'property', 'room', 'beds'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return OwnerBookingResource::collection($bookings)
            ->additional(['success' => true])
            ->response();
    }

    /**
     * Approve a pending booking request for one of the current owner's properties.
     */
    public function approve(Request $request, int $booking): JsonResponse
    {
        return $this->changeStatus($request, $booking, 'approved');
    }

    /**
     * Reject a pending booking request for one of the current owner's properties.
     */
    public function reject(Request $request, int $booking): JsonResponse
    {
        return $this->changeStatus($request, $booking, 'rejected');
    }

    private function changeStatus(Request $request, int $bookingId, string $status): JsonResponse
    {
        $booking = DB::transaction(function () use ($request, $bookingId, $status): Booking {
            $booking = Booking::query()
                ->whereKey($bookingId)
                ->whereHas('property', fn (Builder $query) => $query->where('user_id', $request->user()->id)->whereNull('company_id'))
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== 'pending') {
                throw new ConflictHttpException('Only pending booking requests can be approved or rejected.');
            }

            $property = null;
            $approvedBookingsCount = 0;

            if ($status === 'approved') {
                $property = $booking->property()->lockForUpdate()->firstOrFail();

                if ($property->availability_status !== 'available') {
                    throw new ConflictHttpException('This property is no longer available.');
                }

                if ($property->property_type === 'student') {
                    if ($booking->tenant?->role !== UserRole::Student
                        || ! in_array($booking->tenant?->gender, ['male', 'female'], true)) {
                        throw new ConflictHttpException('Only a student account with a verified gender can occupy student housing.');
                    }

                    $expectedHousingType = $booking->tenant->gender === 'male' ? 'boys' : 'girls';
                    if ($property->housing_type !== $expectedHousingType) {
                        throw new ConflictHttpException('The requester does not match this student housing audience.');
                    }
                }

                $alreadyApprovedForRequester = $property->bookings()
                    ->where('tenant_id', $booking->tenant_id)
                    ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                    ->exists();

                if ($alreadyApprovedForRequester) {
                    throw new ConflictHttpException('This requester already occupies a place in this property.');
                }

                if ($booking->room_id !== null) {
                    $room = $property->rooms()->whereKey($booking->room_id)->lockForUpdate()->firstOrFail();
                    if (! $room->is_active) {
                        throw new ConflictHttpException('The selected room is no longer available.');
                    }

                    $occupiedBeds = (int) $room->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->sum('beds_count');

                    if ($room->pricing_unit === 'room' && $occupiedBeds > 0) {
                        throw new ConflictHttpException('This room has already been booked.');
                    }

                    if ($occupiedBeds + (int) $booking->beds_count > (int) $room->beds_count) {
                        throw new ConflictHttpException('The selected room no longer has enough available beds.');
                    }
                } else {
                    if ($property->rooms()->where('is_active', true)->exists()) {
                        throw new ConflictHttpException('This property now uses room-based booking. Cancel this request and select a room.');
                    }

                    $effectiveCapacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                    if ($effectiveCapacity !== null) {
                        $approvedBookingsCount = $property->bookings()
                            ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                            ->count();

                        if ($approvedBookingsCount >= (int) $effectiveCapacity) {
                            throw new ConflictHttpException('No available places remain in this property.');
                        }
                    }
                }
            }

            $booking->forceFill(['status' => $status])->save();

            if ($property !== null && $booking->room_id !== null) {
                $totalActiveBeds = (int) $property->rooms()->where('is_active', true)->sum('beds_count');
                $occupiedActiveBeds = (int) $property->bookings()
                    ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                    ->whereHas('room', fn (Builder $room) => $room->where('is_active', true))
                    ->sum('beds_count');

                $property->forceFill([
                    'availability_status' => $totalActiveBeds > 0 && $occupiedActiveBeds >= $totalActiveBeds
                        ? 'rented'
                        : 'available',
                ])->save();
            } elseif ($property !== null && ($property->capacity !== null || $property->property_type === 'tenant')) {
                $approvedBookingsCount++;
                $effectiveCapacity = $property->capacity ?? 1;

                if ($approvedBookingsCount >= (int) $effectiveCapacity) {
                    $property->forceFill(['availability_status' => 'rented'])->save();
                }
            }

            return $booking->load(['tenant.studentProfile', 'property', 'room', 'beds']);
        });

        if ($booking->tenant !== null) {
            $approved = $status === 'approved';

            app(NotificationDispatcher::class)->send(
                $booking->tenant,
                $approved ? 'booking_approved' : 'booking_rejected',
                $approved ? 'تم قبول طلب الحجز' : 'تم رفض طلب الحجز',
                $approved
                    ? 'تمت الموافقة على طلب حجزك للعقار «'.$booking->property->title.'».'
                    : 'تم رفض طلب حجزك للعقار «'.$booking->property->title.'».',
                [
                    'booking_id' => (string) $booking->id,
                    'property_id' => (string) $booking->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => $status === 'approved'
                ? 'Booking request approved successfully.'
                : 'Booking request rejected successfully.',
            'data' => [
                'booking' => new OwnerBookingResource($booking),
            ],
        ]);
    }
}
