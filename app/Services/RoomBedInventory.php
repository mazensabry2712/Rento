<?php

namespace App\Services;

use App\Models\PropertyRoom;
use App\Models\PropertyRoomBed;
use Illuminate\Validation\ValidationException;

class RoomBedInventory
{
    public function sync(PropertyRoom $room, int $targetCount): void
    {
        $activeCount = (int) PropertyRoomBed::query()
            ->where('property_room_id', $room->id)
            ->where('is_active', true)
            ->count();

        if ($targetCount > $activeCount) {
            $nextNumber = (int) PropertyRoomBed::query()
                ->where('property_room_id', $room->id)
                ->max('bed_number');

            for ($i = $activeCount; $i < $targetCount; $i++) {
                $nextNumber++;

                PropertyRoomBed::query()->create([
                    'property_room_id' => $room->id,
                    'bed_number' => $nextNumber,
                    'is_active' => true,
                ]);
            }

            return;
        }

        if ($targetCount === $activeCount) {
            return;
        }

        $activeBookings = fn ($query) => $query
            ->whereIn('status', ['pending', 'approved'])
            ->whereNull('occupancy_released_at');

        $unassignedLegacyBookingExists = $room->bookings()
            ->whereIn('status', ['pending', 'approved'])
            ->whereNull('occupancy_released_at')
            ->whereDoesntHave('beds')
            ->exists();

        if ($unassignedLegacyBookingExists) {
            throw ValidationException::withMessages([
                'beds_count' => ['Resolve existing legacy room bookings before reducing this room capacity.'],
            ]);
        }

        $seatsToDeactivate = PropertyRoomBed::query()
            ->where('property_room_id', $room->id)
            ->where('is_active', true)
            ->whereDoesntHave('bookings', $activeBookings)
            ->orderByDesc('bed_number')
            ->limit($activeCount - $targetCount)
            ->get();

        if ($seatsToDeactivate->count() !== $activeCount - $targetCount) {
            throw ValidationException::withMessages([
                'beds_count' => ['The number of beds cannot be lower than the currently reserved beds.'],
            ]);
        }

        PropertyRoomBed::query()
            ->whereKey($seatsToDeactivate->modelKeys())
            ->update(['is_active' => false]);
    }
}
