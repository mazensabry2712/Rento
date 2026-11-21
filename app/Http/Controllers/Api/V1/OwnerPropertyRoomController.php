<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyRoom;
use App\Services\RoomBedInventory;
use App\Support\PropertyDeposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OwnerPropertyRoomController extends Controller
{
    public function index(Request $request, int $property): JsonResponse
    {
        $user = $request->user();
        $isPropertyManager = $user->role->canManageProperties();

        // Owners and brokers can inspect their own listings, including drafts.
        // They can also browse other owners' public inventory through this read-only endpoint.
        $ownedProperty = $isPropertyManager
            ? $user->properties()->whereNull('company_id')->find($property)
            : null;

        if ($ownedProperty !== null) {
            $property = $ownedProperty;
        } else {
            $property = Property::query()
                ->visibleTo($user)
                ->activeCompany()
                ->where('is_approved', true)
                ->where('status', 'approved')
                ->where('is_hidden', false)
                ->findOrFail($property);

            // Student room inventory follows the same boys/girls visibility rule as public
            // property discovery. Tenant visibility is restricted by visibleTo() to regular
            // apartments, so a tenant cannot inspect student rooms or beds.
            if ($user->role === UserRole::Student && $property->property_type === 'student') {
                $housingType = match ($user->gender) {
                    'male' => 'boys',
                    'female' => 'girls',
                    default => null,
                };

                abort_unless($housingType !== null && $property->housing_type === $housingType, 404);
            }
        }

        $rooms = $property->rooms()
            ->with(['photos', 'property'])
            ->with('beds')
            ->when($ownedProperty === null, fn ($query) => $query->where('is_active', true))
            ->get()
            ->map(fn (PropertyRoom $room): array => $this->payload($room, $ownedProperty === null));

        return response()->json([
            'success' => true,
            'data' => ['rooms' => $rooms],
        ]);
    }

    public function store(Request $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $validated = $this->validatedRoom($request, true);
        PropertyDeposit::assertPerBedAmountWithinRent($validated);

        $room = DB::transaction(function () use ($property, $validated): PropertyRoom {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);

            if (! $lockedProperty->rooms()->exists() && $lockedProperty->bookings()->exists()) {
                throw new ConflictHttpException('Room inventory must be configured before booking requests are created for this property.');
            }

            $nextRoomNumber = ((int) PropertyRoom::query()
                ->where('property_id', $lockedProperty->id)
                ->max('room_number')) + 1;
            $room = $lockedProperty->rooms()->create(array_merge($validated, [
                'room_number' => $nextRoomNumber,
            ]));
            app(RoomBedInventory::class)->sync($room, (int) $room->beds_count);
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);

            return $room;
        });

        return response()->json([
            'success' => true,
            'message' => 'Room created successfully.',
            'data' => ['room' => $this->payload($room->load(['photos', 'property', 'beds']))],
        ], 201);
    }

    public function update(Request $request, int $property, int $room): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $room = $property->rooms()->findOrFail($room);
        $validated = $this->validatedRoom($request, false);

        DB::transaction(function () use ($property, $room, $validated): void {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $lockedRoom = PropertyRoom::query()->where('property_id', $property->id)
                ->lockForUpdate()->findOrFail($room->id);

            if (array_intersect([
                'deposit_per_bed_amount',
                'monthly_price',
                'pricing_unit',
                'beds_count',
                'whole_room_discount_percent',
            ], array_keys($validated)) !== []) {
                PropertyDeposit::assertPerBedAmountWithinRent($validated, $lockedRoom);
            }

            if (isset($validated['pricing_unit'])
                && $validated['pricing_unit'] !== $lockedRoom->pricing_unit
                && $lockedRoom->bookings()->exists()) {
                throw new ConflictHttpException('Room pricing unit cannot change after booking history exists.');
            }

            if (array_key_exists('is_active', $validated)
                && ! filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN)
                && $lockedRoom->bookings()->whereIn('status', ['pending', 'approved'])->exists()) {
                throw new ConflictHttpException('A room with pending or approved booking requests cannot be deactivated.');
            }

            if (isset($validated['beds_count'])) {
                $occupied = (int) $lockedRoom->bookings()
                    ->whereIn('status', ['pending', 'approved'])
                    ->whereNull('occupancy_released_at')
                    ->sum('beds_count');

                if ($validated['beds_count'] < $occupied) {
                    throw ValidationException::withMessages([
                        'beds_count' => ['The number of beds cannot be lower than the currently occupied beds.'],
                    ]);
                }
            }

            $lockedRoom->fill($validated)->save();
            if (isset($validated['beds_count'])) {
                app(RoomBedInventory::class)->sync($lockedRoom, (int) $validated['beds_count']);
            }
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);
        });

        return response()->json([
            'success' => true,
            'message' => 'Room updated successfully.',
            'data' => ['room' => $this->payload($room->fresh()->load(['photos', 'property', 'beds']))],
        ]);
    }

    public function destroy(Request $request, int $property, int $room): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);

        DB::transaction(function () use ($property, $room): void {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $lockedRoom = $lockedProperty->rooms()->lockForUpdate()->findOrFail($room);

            if ($lockedRoom->bookings()->exists()) {
                throw new ConflictHttpException('A room with booking history cannot be deleted. Mark it inactive instead.');
            }

            if ($lockedRoom->photos()->exists()) {
                throw new ConflictHttpException('Delete the room photos before deleting this room.');
            }

            if ($lockedProperty->rooms()->count() <= 1) {
                throw new ConflictHttpException('A room-based property must retain at least one room. Add another room before deleting this one.');
            }

            $lockedRoom->delete();
            $this->syncPropertyRoomTotals($lockedProperty);
            $this->returnPropertyToReview($lockedProperty);
        });

        return response()->json([
            'success' => true,
            'message' => 'Room deleted successfully.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedRoom(Request $request, bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$presence, 'string', 'min:1', 'max:120'],
            'monthly_price' => [$presence, 'numeric', 'gt:0', 'max:99999999'],
            'pricing_unit' => [$presence, 'string', 'in:bed,room'],
            'beds_count' => [$presence, 'integer', 'min:1', 'max:50'],
            'whole_room_discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'deposit_per_bed_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999'],
            'deposit_per_bed_terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'has_window' => ['sometimes', 'boolean'],
            'has_balcony' => ['sometimes', 'boolean'],
            'has_ac' => ['sometimes', 'boolean'],
            'has_fan' => ['sometimes', 'boolean'],
            'has_private_bathroom' => ['sometimes', 'boolean'],
            'has_desk' => ['sometimes', 'boolean'],
            'has_wardrobe' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PropertyRoom $room, bool $publicAccess = false): array
    {
        $occupied = array_key_exists('approved_booked_beds_count', $room->getAttributes())
            ? (int) $room->approved_booked_beds_count
            : (int) $room->bookings()->where('status', 'approved')
                ->whereNull('occupancy_released_at')->sum('beds_count');
        $reserved = array_key_exists('reserved_booked_beds_count', $room->getAttributes())
            ? (int) $room->reserved_booked_beds_count
            : (int) $room->bookings()->whereIn('status', ['pending', 'approved'])
                ->whereNull('occupancy_released_at')->sum('beds_count');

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
            'occupied_beds' => $occupied,
            'reserved_beds' => $reserved,
            'available_beds' => max(0, (int) $room->beds_count - $reserved),
            'beds' => $room->relationLoaded('beds') ? $room->beds->map(fn ($bed): array => [
                'id' => $bed->id,
                'bed_number' => (int) $bed->bed_number,
                'status' => (bool) $bed->is_reserved ? 'reserved' : 'available',
                'is_available' => ! (bool) $bed->is_reserved,
            ])->values()->all() : [],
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
                'url' => $publicAccess
                    ? route('api.v1.properties.photos.show', [$room->property->slug, $photo->id])
                    : route('api.v1.owner.properties.photos.show', [$room->property->id, $photo->id]),
            ])->values()->all() : [],
        ];
    }

    private function syncPropertyRoomTotals(Property $property): void
    {
        $activeRooms = PropertyRoom::query()
            ->where('property_id', $property->id)
            ->where('is_active', true);
        $attributes = [
            'rooms_count' => PropertyRoom::query()->where('property_id', $property->id)->count(),
        ];

        $minimumRoomPrice = (clone $activeRooms)->min('monthly_price');
        if ($minimumRoomPrice !== null) {
            $attributes['monthly_price'] = $minimumRoomPrice;

            if (! $property->deposit_is_offer) {
                $attributes['deposit_amount'] = $minimumRoomPrice;
            }
        }

        if ($property->rooms()->exists()) {
            $capacity = (int) (clone $activeRooms)->sum('beds_count');
            $occupied = (int) $property->bookings()
                ->where('status', 'approved')
                ->whereNull('occupancy_released_at')
                ->whereIn('room_id', (clone $activeRooms)->select('id'))
                ->sum('beds_count');

            if ($property->property_type === 'student') {
                $attributes['capacity'] = $capacity;
            }

            $attributes['availability_status'] = $capacity > 0 && $occupied < $capacity
                ? 'available'
                : 'rented';
        }

        $property->forceFill($attributes)->save();
    }

    private function returnPropertyToReview(Property $property): void
    {
        if ($property->submitted_at === null) {
            return;
        }

        $property->forceFill([
            'status' => 'pending',
            'is_approved' => false,
            'submitted_at' => now(),
            'rejection_reason' => null,
            'cancellation_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_user_id' => null,
            'reviewed_by_admin_id' => null,
            'reviewed_at' => null,
        ])->save();
    }
}
