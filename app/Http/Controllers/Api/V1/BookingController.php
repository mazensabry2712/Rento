<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBookingRequest;
use App\Http\Resources\Api\V1\BookingDetailResource;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Property;
use App\Services\NotificationDispatcher;
use App\Support\PropertyDeposit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class BookingController extends Controller
{
    /**
     * Create a booking for an approved and available property.
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $booking = DB::transaction(function () use ($request, $validated): Booking {
            $propertyReference = Property::query()
                ->select(['id', 'company_id'])
                ->find($validated['property_id']);

            if ($propertyReference === null) {
                throw ValidationException::withMessages([
                    'property_id' => ['This property is no longer available for booking.'],
                ]);
            }

            if ($propertyReference->company_id !== null) {
                $company = Company::query()
                    ->lockForUpdate()
                    ->find($propertyReference->company_id);

                if ($company === null || $company->status !== 'active') {
                    throw ValidationException::withMessages([
                        'property_id' => ['This property is no longer available for booking.'],
                    ]);
                }
            }

            $property = Property::query()
                ->whereKey($validated['property_id'])
                ->visibleTo($request->user())
                ->activeCompany()
                ->where('status', 'approved')
                ->where('is_approved', true)
                ->where('availability_status', 'available')
                ->where('is_hidden', false)
                ->lockForUpdate()
                ->first();

            if (! $property) {
                throw ValidationException::withMessages([
                    'property_id' => ['This property is no longer available for booking.'],
                ]);
            }

            if ($property->property_type === 'student') {
                if ($request->user()->role !== UserRole::Student
                    || ! in_array($request->user()->gender, ['male', 'female'], true)) {
                    throw ValidationException::withMessages([
                        'property_id' => ['Only a verified-gender student account can request student housing.'],
                    ]);
                }

                $expectedHousingType = $request->user()->gender === 'male' ? 'boys' : 'girls';

                if ($property->housing_type !== $expectedHousingType) {
                    throw ValidationException::withMessages([
                        'property_id' => ['This student housing is not available for your gender.'],
                    ]);
                }
            }

            $hasActiveBooking = $property->bookings()
                ->where('tenant_id', $request->user()->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereNull('occupancy_released_at')
                ->exists();

            if ($hasActiveBooking) {
                throw ValidationException::withMessages([
                    'property_id' => ['You already have an active booking request for this property.'],
                ]);
            }

            $activeRooms = $property->rooms()->where('is_active', true);
            $hasRooms = (clone $activeRooms)->exists();
            $roomId = $validated['room_id'] ?? null;
            $bedsCount = 1;
            $depositRentAmount = (float) $property->monthly_price;
            $rentSnapshot = [
                'amount' => (float) $property->monthly_price,
                'currency' => 'EGP',
                'pricing_unit' => 'property',
                'unit_price' => (float) $property->monthly_price,
                'beds_count' => 1,
                'room_name' => null,
            ];

            if ($hasRooms) {
                if ($roomId === null) {
                    throw ValidationException::withMessages([
                        'room_id' => ['Choose one of the available rooms before requesting this property.'],
                    ]);
                }

                $room = (clone $activeRooms)->lockForUpdate()->whereKey($roomId)->first();
                if ($room === null) {
                    throw ValidationException::withMessages([
                        'room_id' => ['The selected room is not active in this property.'],
                    ]);
                }

                $occupiedBeds = (int) $room->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->sum('beds_count');

                if ($room->pricing_unit === 'room') {
                    if ($occupiedBeds > 0) {
                        throw ValidationException::withMessages([
                            'room_id' => ['This room has already been booked.'],
                        ]);
                    }

                    $bedsCount = (int) $room->beds_count;
                    $rentAmount = (float) $room->monthly_price;
                } else {
                    $bedsCount = (int) ($validated['beds_count'] ?? 1);
                    if ($bedsCount > ((int) $room->beds_count - $occupiedBeds)) {
                        throw ValidationException::withMessages([
                            'beds_count' => ['The selected room does not have enough available beds.'],
                        ]);
                    }

                    $rentAmount = round((float) $room->monthly_price * $bedsCount, 2);
                }

                $depositRentAmount = $rentAmount;
                $rentSnapshot = [
                    'amount' => $rentAmount,
                    'currency' => 'EGP',
                    'pricing_unit' => $room->pricing_unit,
                    'unit_price' => (float) $room->monthly_price,
                    'beds_count' => $bedsCount,
                    'room_name' => $room->name,
                ];
            } else {
                if ($roomId !== null || isset($validated['beds_count'])) {
                    throw ValidationException::withMessages([
                        'room_id' => ['This property does not use room-based bookings.'],
                    ]);
                }

                $effectiveCapacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                if ($effectiveCapacity !== null) {
                    $approvedBookingsCount = $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->count();

                    if ($approvedBookingsCount >= (int) $effectiveCapacity) {
                        throw ValidationException::withMessages([
                            'property_id' => ['No available places remain in this property.'],
                        ]);
                    }
                }
            }

            return Booking::query()->create([
                'property_id' => $property->id,
                'tenant_id' => $request->user()->id,
                'room_id' => $roomId,
                'beds_count' => $bedsCount,
                'rent_snapshot' => $rentSnapshot,
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
                'deposit_snapshot' => PropertyDeposit::snapshot($property, $depositRentAmount),
            ]);
        });

        $booking->load('property.owner');

        if ($booking->property?->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $booking->property->owner,
                'booking_received',
                'طلب حجز جديد',
                'تم إرسال طلب حجز جديد للعقار «'.$booking->property->title.'».',
                [
                    'booking_id' => (string) $booking->id,
                    'property_id' => (string) $booking->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking request created successfully.',
            'data' => [
                'booking' => [
                    'id' => $booking->id,
                    'status' => $booking->status,
                    'property_id' => $booking->property_id,
                    'property_code' => $booking->property?->code,
                    'notes' => $booking->notes,
                    'room_id' => $booking->room_id,
                    'beds_count' => (int) $booking->beds_count,
                    'rent' => $booking->rent_snapshot,
                    'deposit' => PropertyDeposit::normalizeSnapshot($booking->deposit_snapshot),
                    'created_at' => $booking->created_at,
                ],
            ],
        ], 201);
    }

    /**
     * List only the current requester's bookings.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
        ]);

        $bookings = Booking::query()
            ->where('tenant_id', $request->user()->id)
            ->whereHas('property', fn (Builder $query) => $query->visibleTo($request->user()))
            ->when(
                isset($validated['status']),
                fn (Builder $query) => $query->where('status', $validated['status']),
            )
            ->with(['property.photos', 'property.owner', 'room.photos'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return BookingResource::collection($bookings)
            ->additional(['success' => true])
            ->response();
    }

    /**
     * Show a booking only to the requester who created it.
     */
    public function show(Request $request, int $booking): JsonResponse
    {
        $booking = Booking::query()
            ->where('tenant_id', $request->user()->id)
            ->whereHas('property', fn (Builder $query) => $query->visibleTo($request->user()))
            ->with(['property.photos', 'property.amenities', 'property.owner', 'room.photos'])
            ->findOrFail($booking);

        return response()->json([
            'success' => true,
            'data' => [
                'booking' => new BookingDetailResource($booking),
            ],
        ]);
    }

    /**
     * Cancel a pending booking owned by the current requester.
     */
    public function destroy(Request $request, int $booking): JsonResponse
    {
        $booking = DB::transaction(function () use ($request, $booking): Booking {
            $booking = Booking::query()
                ->where('tenant_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($booking);

            if ($booking->status !== 'pending') {
                throw new ConflictHttpException(
                    'Only pending booking requests can be cancelled.',
                );
            }

            $booking->forceFill(['status' => 'cancelled'])->save();

            return $booking;
        });

        $booking->load('property.owner');

        if ($booking->property?->owner !== null) {
            app(NotificationDispatcher::class)->send(
                $booking->property->owner,
                'booking_cancelled',
                'إلغاء طلب الحجز',
                'تم إلغاء طلب الحجز الخاص بالعقار «'.$booking->property->title.'».',
                [
                    'booking_id' => (string) $booking->id,
                    'property_id' => (string) $booking->property_id,
                ],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking request cancelled successfully.',
            'data' => [
                'id' => $booking->id,
                'status' => $booking->status,
            ],
        ]);
    }
}
