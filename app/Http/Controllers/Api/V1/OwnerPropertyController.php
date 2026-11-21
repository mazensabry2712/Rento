<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePropertyRequest;
use App\Http\Requests\Api\V1\UpdatePropertyAvailabilityRequest;
use App\Http\Requests\Api\V1\UpdatePropertyRequest;
use App\Http\Requests\Api\V1\UploadPropertyPhotosRequest;
use App\Http\Resources\Api\V1\PropertyResource;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Support\PropertyDeposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OwnerPropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $properties = $request->user()
            ->properties()
            ->whereNull('company_id')
            ->with(['photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->latest()
            ->paginate(20);

        return PropertyResource::collection($properties)
            ->additional(['success' => true])
            ->response();
    }

    public function store(StorePropertyRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $amenityIds = $validated['amenities'] ?? [];
        $deposit = $validated['deposit'] ?? null;
        unset($validated['amenities'], $validated['deposit']);

        $property = DB::transaction(function () use ($request, $validated, $amenityIds, $deposit): Property {
            $depositAttributes = PropertyDeposit::toAttributes($deposit);
            $depositAttributes += [
                'deposit_amount' => $validated['monthly_price'] ?? null,
                'deposit_is_offer' => false,
            ];

            $property = $request->user()->properties()->create(array_merge(
                $validated,
                $depositAttributes,
            ));

            if ($amenityIds !== []) {
                $property->amenities()->sync($amenityIds);
            }

            return $property;
        });

        $property->refresh()->load(['photos', 'amenities', 'rooms.photos']);
        $this->loadApprovedBookingsCount($property);

        return response()->json([
            'success' => true,
            'message' => 'Property created successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['photos', 'amenities', 'rooms.photos'])),
            ],
        ], 201);
    }

    public function show(Request $request, int $property): JsonResponse
    {
        $property = $request->user()
            ->properties()
            ->whereNull('company_id')
            ->with(['photos', 'amenities', 'rooms.photos'])
            ->withApprovedBookingsCount()
            ->findOrFail($property);

        return response()->json([
            'success' => true,
            'data' => [
                'property' => new PropertyResource($property),
            ],
        ]);
    }

    public function update(UpdatePropertyRequest $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $validated = $request->validated();
        $amenitiesWereSent = array_key_exists('amenities', $validated);
        $depositWasSent = array_key_exists('deposit', $validated);
        $deposit = $validated['deposit'] ?? null;
        $amenityIds = $validated['amenities'] ?? [];
        unset($validated['amenities'], $validated['deposit']);

        DB::transaction(function () use ($property, $validated, $amenityIds, $amenitiesWereSent, $depositWasSent, $deposit): void {
            $property->newQuery()
                ->whereKey($property->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $property->refresh();
            $originalPropertyType = $property->property_type;
            $hasRoomInventory = $property->rooms()->exists();

            if ($hasRoomInventory) {
                foreach (['monthly_price', 'capacity', 'rooms_count'] as $derivedField) {
                    if (! array_key_exists($derivedField, $validated)) {
                        continue;
                    }

                    $matchesCurrent = match ($derivedField) {
                        'monthly_price' => number_format((float) $validated[$derivedField], 2, '.', '')
                            === number_format((float) $property->monthly_price, 2, '.', ''),
                        default => (int) $validated[$derivedField] === (int) $property->{$derivedField},
                    };

                    if (! $matchesCurrent) {
                        throw ValidationException::withMessages([
                            $derivedField => ['This value is calculated from the room inventory. Update the individual rooms instead.'],
                        ]);
                    }
                }
            }

            $property->fill($validated);

            if ($depositWasSent) {
                $depositAttributes = PropertyDeposit::toAttributes($deposit);

                if (array_key_exists('amount', $deposit ?? [])) {
                    $depositAttributes['deposit_is_offer'] = true;
                } elseif (! $property->deposit_is_offer) {
                    $depositAttributes['deposit_amount'] = $property->monthly_price;
                    $depositAttributes['deposit_is_offer'] = false;
                }

                $property->fill($depositAttributes);
            } elseif (! $property->deposit_is_offer) {
                $property->forceFill(['deposit_amount' => $property->monthly_price]);
            }

            if ($property->property_type === 'tenant') {
                $property->forceFill([
                    'capacity' => null,
                    'housing_type' => null,
                ]);
            }

            $hasActiveBookingRequests = $property->bookings()
                ->whereIn('status', ['pending', 'approved'])
                ->exists();

            if ($hasActiveBookingRequests && $property->property_type !== $originalPropertyType) {
                throw ValidationException::withMessages([
                    'property_type' => ['Property type cannot change while pending or approved booking requests exist.'],
                ]);
            }

            if ($hasRoomInventory) {
                $activeRoomIds = DB::table('property_rooms')
                    ->where('property_id', $property->id)
                    ->where('is_active', true)
                    ->select('id');
                $effectiveCapacity = (int) DB::table('property_rooms')
                    ->where('property_id', $property->id)
                    ->where('is_active', true)
                    ->sum('beds_count');
                $occupiedBeds = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereIn('room_id', $activeRoomIds)
                    ->sum('beds_count');
            } else {
                $effectiveCapacity = $property->capacity
                    ?? ($property->property_type === 'tenant' ? 1 : null);
                $occupiedBeds = (int) $property->bookings()
                    ->where('status', 'approved')
                    ->whereNull('occupancy_released_at')
                    ->whereNull('room_id')
                    ->sum('beds_count');
            }

            if ($effectiveCapacity !== null && $effectiveCapacity < $occupiedBeds) {
                throw ValidationException::withMessages([
                    'capacity' => ['Total capacity cannot be lower than the number of occupied beds.'],
                ]);
            }

            if ($effectiveCapacity !== null && $effectiveCapacity === $occupiedBeds) {
                $property->forceFill(['availability_status' => 'rented']);
            } elseif (! $hasRoomInventory
                && array_key_exists('capacity', $validated)
                && $effectiveCapacity !== null
                && $effectiveCapacity > $occupiedBeds) {
                $property->forceFill(['availability_status' => 'available']);
            } elseif (! $hasRoomInventory && $property->capacity !== null && (int) $property->capacity > $occupiedBeds) {
                $property->forceFill(['availability_status' => 'available']);
            }

            if ($property->submitted_at !== null) {
                $property->forceFill([
                    'status' => 'pending',
                    'is_approved' => false,
                    'submitted_at' => now(),
                    'cancellation_reason' => null,
                    'cancelled_at' => null,
                    'cancelled_by_user_id' => null,
                    'reviewed_by_admin_id' => null,
                    'reviewed_at' => null,
                ]);
            }

            $property->save();

            if ($amenitiesWereSent) {
                $property->amenities()->sync($amenityIds);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Property updated successfully.',
            'data' => [
                'property' => new PropertyResource($this->loadApprovedBookingsCount($property->fresh()->load(['photos', 'amenities', 'rooms.photos']))),
            ],
        ]);
    }

    public function submit(Request $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);

        if (! filled($property->address_description) || $property->floor_number === null) {
            throw ValidationException::withMessages([
                'address_description' => ['The detailed address is required before submitting the property.'],
                'floor_number' => ['The floor number is required before submitting the property.'],
            ]);
        }

        if ($property->status === 'pending' && $property->submitted_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'This property is already waiting for review.',
            ], Response::HTTP_CONFLICT);
        }

        $property->forceFill([
            'status' => 'pending',
            'is_approved' => false,
            'submitted_at' => now(),
            'cancellation_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_user_id' => null,
            'reviewed_by_admin_id' => null,
            'reviewed_at' => null,
        ])->save();

        $this->loadApprovedBookingsCount($property);

        return response()->json([
            'success' => true,
            'message' => 'Property submitted for review successfully.',
            'data' => [
                'property' => new PropertyResource($property->load(['photos', 'amenities', 'rooms.photos'])),
            ],
        ]);
    }

    public function uploadPhotos(UploadPropertyPhotosRequest $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $validated = $request->validated();
        $createdPhotos = [];
        $storedPaths = [];
        $roomId = $validated['room_id'] ?? null;
        $incomingPhotoCount = count($request->file('photos', []));

        try {
            DB::transaction(function () use (
                $request,
                $property,
                $validated,
                $roomId,
                $incomingPhotoCount,
                &$createdPhotos,
                &$storedPaths,
            ): void {
                $lockedProperty = Property::query()
                    ->whereKey($property->id)
                    ->where('user_id', $request->user()->id)
                    ->whereNull('company_id')
                    ->lockForUpdate()
                    ->firstOrFail();

                $existingPhotoCount = $lockedProperty->photos()->count();
                if ($existingPhotoCount + $incomingPhotoCount > 30) {
                    throw ValidationException::withMessages([
                        'photos' => ['A property cannot have more than 30 photos in total.'],
                    ]);
                }

                if ($roomId !== null) {
                    $roomExists = $lockedProperty->rooms()
                        ->lockForUpdate()
                        ->whereKey($roomId)
                        ->exists();

                    if (! $roomExists) {
                        throw ValidationException::withMessages([
                            'room_id' => ['The selected room does not belong to this property.'],
                        ]);
                    }
                }

                foreach ($request->file('photos', []) as $index => $photo) {
                    $path = $photo->store('properties/'.$lockedProperty->id, 'all_photos');

                    if (! is_string($path)) {
                        throw new \RuntimeException('A property photo could not be stored.');
                    }

                    $storedPaths[] = $path;
                    $createdPhotos[] = $lockedProperty->photos()->create([
                        'category' => $validated['category'],
                        'room_id' => $roomId,
                        'space_label' => $validated['space_label'] ?? null,
                        'disk' => 'all_photos',
                        'storage_path' => $path,
                        'sort_order' => $existingPhotoCount + $index,
                        'is_cover' => $existingPhotoCount === 0 && $index === 0,
                    ]);
                }

                $this->sendSubmittedPropertyBackToReview($lockedProperty);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                Storage::disk('all_photos')->delete($storedPath);
            }

            throw $exception;
        }

        $property->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Property photos uploaded successfully.',
            'data' => [
                'photos' => collect($createdPhotos)->map(fn (PropertyPhoto $photo): array => [
                    'id' => $photo->id,
                    'category' => $photo->category,
                    'room_id' => $photo->room_id,
                    'space_label' => $photo->space_label,
                    'url' => route('api.v1.owner.properties.photos.show', [$property->id, $photo->id]),
                    'sort_order' => $photo->sort_order,
                    'is_cover' => $photo->is_cover,
                ]),
                'approval_status' => $property->approval_status,
            ],
        ], 201);
    }

    public function deletePhoto(Request $request, int $property, int $photo): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $propertyPhoto = $property->photos()->findOrFail($photo);

        Storage::disk($propertyPhoto->disk)->delete($propertyPhoto->storage_path);
        $propertyPhoto->delete();
        $this->sendSubmittedPropertyBackToReview($property);

        return response()->json([
            'success' => true,
            'message' => 'Property photo deleted successfully.',
            'data' => [
                'approval_status' => $property->fresh()->approval_status,
            ],
        ]);
    }

    public function updateVisibility(Request $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->findOrFail($property);
        $validated = $request->validate([
            'is_hidden' => ['required', 'boolean'],
        ]);

        $property->forceFill(['is_hidden' => (bool) $validated['is_hidden']])->save();

        return response()->json([
            'success' => true,
            'message' => $property->is_hidden ? 'Property hidden successfully.' : 'Property restored successfully.',
            'data' => ['property' => new PropertyResource($this->loadApprovedBookingsCount($property->fresh()->load([
                'owner', 'company', 'photos', 'amenities', 'rooms.photos',
            ])))],
        ]);
    }

    public function updateAvailability(UpdatePropertyAvailabilityRequest $request, int $property): JsonResponse
    {
        $validated = $request->validated();

        $record = DB::transaction(function () use ($request, $property, $validated): Property {
            $lockedProperty = Property::query()
                ->where('user_id', $request->user()->id)
                ->whereNull('company_id')
                ->whereKey($property)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedProperty->is_approved) {
                throw new ConflictHttpException('Availability can only be changed after approval.');
            }

            if ($validated['availability_status'] === 'available') {
                $hasRoomInventory = $lockedProperty->rooms()->exists();

                if ($hasRoomInventory) {
                    $activeRooms = $lockedProperty->rooms()->where('is_active', true);
                    $capacity = (int) (clone $activeRooms)->sum('beds_count');
                    $occupiedBeds = (int) $lockedProperty->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereIn('room_id', (clone $activeRooms)->select('id'))
                        ->sum('beds_count');
                } else {
                    $capacity = $lockedProperty->capacity
                        ?? ($lockedProperty->property_type === 'tenant' ? 1 : null);
                    $occupiedBeds = (int) $lockedProperty->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->sum('beds_count');
                }

                if ($capacity !== null && $occupiedBeds >= (int) $capacity) {
                    throw ValidationException::withMessages([
                        'availability_status' => ['No available places remain in this property.'],
                    ]);
                }
            }

            $lockedProperty->update($validated);

            return $lockedProperty;
        });

        $record->load(['owner', 'company', 'photos', 'amenities', 'rooms.photos']);
        $this->loadApprovedBookingsCount($record);

        return response()->json([
            'success' => true,
            'message' => 'Property availability updated successfully.',
            'data' => ['property' => new PropertyResource($record)],
        ]);
    }

    public function destroy(Request $request, int $property): JsonResponse
    {
        $property = $request->user()->properties()->whereNull('company_id')->with('photos')->findOrFail($property);

        foreach ($property->photos as $photo) {
            Storage::disk($photo->disk)->delete($photo->storage_path);
        }

        $property->delete();

        return response()->json([
            'success' => true,
            'message' => 'Property archived successfully.',
        ]);
    }

    private function loadApprovedBookingsCount(Property $property): Property
    {
        $approved = fn ($bookings) => $bookings->where('status', 'approved');
        $occupying = fn ($bookings) => $bookings
            ->where('status', 'approved')
            ->whereNull('occupancy_released_at');

        return $property
            ->loadCount(['bookings as approved_bookings_count' => $approved])
            ->loadSum(['bookings as approved_booked_beds_count' => $occupying], 'beds_count');
    }

    private function sendSubmittedPropertyBackToReview(Property $property): void
    {
        if ($property->submitted_at !== null) {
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
}
