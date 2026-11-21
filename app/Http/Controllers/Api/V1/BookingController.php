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
            $bookingRoom = null;
            $roomBedIds = [];
            $bookingMode = null;
            $bedsCount = 1;
            $depositRentAmount = $property->monthly_price === null
                ? null
                : (float) $property->monthly_price;
            $rentSnapshot = [
                'amount' => $depositRentAmount,
                'currency' => 'EGP',
                'pricing_unit' => 'property',
                'unit_price' => $depositRentAmount,
                'beds_count' => 1,
                'room_name' => null,
                'bed_numbers' => [],
                'discount_percent' => 0,
                'discount_amount' => 0,
            ];

            if ($hasRooms) {
                if ($roomId === null) {
                    throw ValidationException::withMessages([
                        'room_id' => ['Choose a room and a bed, or choose the entire room before requesting this property.'],
                    ]);
                }

                $room = (clone $activeRooms)->whereKey($roomId)->lockForUpdate()->first();
                if ($room === null) {
                    throw ValidationException::withMessages([
                        'room_id' => ['The selected room is not active in this property.'],
                    ]);
                }

                $bookingRoom = $room;

                $activeReservation = fn (Builder $bookings) => $bookings
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at');

                $legacyUnassignedBookingExists = $room->bookings()
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at')
                    ->whereDoesntHave('beds')
                    ->exists();

                $requestedMode = $validated['booking_mode'] ?? null;
                if ($requestedMode === null) {
                    // Backward compatibility for existing mobile clients:
                    // old bed requests are assigned the first available concrete seats,
                    // while old room-priced listings continue to reserve the full room.
                    $requestedMode = $room->pricing_unit === 'room' ? 'whole_room' : 'bed';
                }

                if ($requestedMode === 'whole_room') {
                    if ($room->pricing_unit === 'bed' && $legacyUnassignedBookingExists) {
                        throw ValidationException::withMessages([
                            'room_id' => ['An older booking request for this room must be resolved before the entire room can be reserved.'],
                        ]);
                    }

                    if ($room->bookings()->where($activeReservation)->exists()) {
                        throw ValidationException::withMessages([
                            'room_id' => ['This room has an active booking request and cannot be reserved as a whole.'],
                        ]);
                    }

                    $selectedBeds = $room->beds()->lockForUpdate()->get();
                    if ($selectedBeds->count() !== (int) $room->beds_count || $selectedBeds->isEmpty()) {
                        throw ValidationException::withMessages([
                            'room_id' => ['The room seat inventory is incomplete. Contact the property owner.'],
                        ]);
                    }

                    $roomBedIds = $selectedBeds->modelKeys();
                    $bedsCount = $selectedBeds->count();
                    $bookingMode = 'whole_room';

                    if ($room->pricing_unit === 'bed') {
                        $baseAmount = round((float) $room->monthly_price * $bedsCount, 2);
                        $discountPercent = (float) $room->whole_room_discount_percent;
                        $discountAmount = round($baseAmount * $discountPercent / 100, 2);
                        $rentAmount = round($baseAmount - $discountAmount, 2);
                    } else {
                        $baseAmount = (float) $room->monthly_price;
                        $discountPercent = 0.0;
                        $discountAmount = 0.0;
                        $rentAmount = $baseAmount;
                    }
                } else {
                    if ($room->pricing_unit !== 'bed') {
                        throw ValidationException::withMessages([
                            'booking_mode' => ['This room is configured for whole-room booking only.'],
                        ]);
                    }

                    if ($legacyUnassignedBookingExists) {
                        throw ValidationException::withMessages([
                            'room_id' => ['An older booking request for this room must be resolved before individual beds can be reserved.'],
                        ]);
                    }

                    if (isset($validated['bed_ids'])) {
                        $selectedBeds = $room->beds()
                            ->whereIn('id', $validated['bed_ids'])
                            ->lockForUpdate()
                            ->get();

                        if ($selectedBeds->count() !== count($validated['bed_ids'])) {
                            throw ValidationException::withMessages([
                                'bed_ids' => ['One or more selected beds do not belong to this active room.'],
                            ]);
                        }

                        if ($selectedBeds->contains(fn ($bed): bool => (bool) $bed->is_reserved)) {
                            throw ValidationException::withMessages([
                                'bed_ids' => ['One or more selected beds are no longer available. Refresh the room and choose again.'],
                            ]);
                        }
                    } else {
                        // Old clients send beds_count rather than explicit bed IDs.
                        $requestedBedsCount = (int) ($validated['beds_count'] ?? 1);
                        $selectedBeds = $room->beds()
                            ->whereDoesntHave('bookings', $activeReservation)
                            ->lockForUpdate()
                            ->limit($requestedBedsCount)
                            ->get();

                        if ($selectedBeds->count() !== $requestedBedsCount) {
                            throw ValidationException::withMessages([
                                'beds_count' => ['The selected room does not have enough available beds.'],
                            ]);
                        }
                    }

                    $roomBedIds = $selectedBeds->modelKeys();
                    $bedsCount = $selectedBeds->count();
                    $bookingMode = 'bed';
                    $baseAmount = round((float) $room->monthly_price * $bedsCount, 2);
                    $discountPercent = 0.0;
                    $discountAmount = 0.0;
                    $rentAmount = $baseAmount;
                }

                $depositRentAmount = $rentAmount;
                $rentSnapshot = [
                    'amount' => $rentAmount,
                    'base_amount' => $baseAmount,
                    'currency' => 'EGP',
                    'pricing_unit' => $bookingMode,
                    'unit_price' => (float) $room->monthly_price,
                    'beds_count' => $bedsCount,
                    'room_id' => $room->id,
                    'room_number' => (int) $room->room_number,
                    'room_name' => $room->name,
                    'bed_numbers' => $selectedBeds->pluck('bed_number')->map(fn ($number): int => (int) $number)->values()->all(),
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $discountAmount,
                ];
            } else {
                if ($roomId !== null || isset($validated['beds_count']) || isset($validated['bed_ids']) || isset($validated['booking_mode'])) {
                    throw ValidationException::withMessages([
                        'room_id' => ['This property does not use room-based bookings.'],
                    ]);
                }

                if ($property->monthly_price === null) {
                    throw ValidationException::withMessages([
                        'property_id' => ['This property is not ready for booking until its monthly rent is configured.'],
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

            if ($bookingRoom !== null && $bookingRoom->deposit_per_bed_amount !== null) {
                PropertyDeposit::assertPerBedAmountWithinRent([
                    'deposit_per_bed_amount' => $bookingRoom->deposit_per_bed_amount,
                ], $bookingRoom);
            }

            $booking = Booking::query()->create([
                'property_id' => $property->id,
                'tenant_id' => $request->user()->id,
                'room_id' => $roomId,
                'beds_count' => $bedsCount,
                'booking_mode' => $bookingMode,
                'rent_snapshot' => $rentSnapshot,
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
                'deposit_snapshot' => $bookingRoom !== null
                    ? PropertyDeposit::forRoomBooking($property, $bookingRoom, $bedsCount, $depositRentAmount)
                    : PropertyDeposit::snapshot($property, $depositRentAmount),
            ]);

            if ($roomBedIds !== []) {
                $booking->beds()->sync($roomBedIds);
            }

            return $booking;
        });

        $booking->load(['property.owner', 'room', 'beds']);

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
                    'booking_mode' => $booking->booking_mode,
                    'beds_count' => (int) $booking->beds_count,
                    'beds' => $booking->beds->map(fn ($bed): array => [
                        'id' => $bed->id,
                        'bed_number' => (int) $bed->bed_number,
                    ])->values()->all(),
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
            ->with(['property.photos', 'property.owner', 'room.photos', 'beds'])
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
            ->with(['property.photos', 'property.amenities', 'property.owner', 'room.photos', 'beds'])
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
