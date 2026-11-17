<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RentalHandoverService
{
    /**
     * @param  array{checklist: array<string, mixed>, notes?: string|null}  $attributes
     */
    public function submit(Rental $rental, User $actor, string $type, array $attributes): RentalHandover
    {
        return DB::transaction(function () use ($rental, $actor, $type, $attributes): RentalHandover {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);

            if ($type === 'check-in') {
                if ($lockedRental->status !== 'confirmed') {
                    throw new ConflictHttpException('Check-in is available only after the rental proposal is confirmed.');
                }

                if ($lockedRental->starts_on->isFuture()) {
                    throw new ConflictHttpException('Check-in cannot be recorded before the agreed start date.');
                }
            } elseif ($type === 'check-out') {
                if ($lockedRental->status !== 'active') {
                    throw new ConflictHttpException('Check-out is available only after a confirmed check-in.');
                }
            } else {
                throw new ConflictHttpException('Unsupported handover type.');
            }

            if ($lockedRental->handovers()->where('type', $type)->exists()) {
                throw new ConflictHttpException('A handover record already exists. Revise a disputed record instead.');
            }

            return $lockedRental->handovers()->create([
                'type' => $type,
                'status' => 'pending_confirmation',
                'submitted_by_user_id' => $actor->id,
                'recorded_at' => now(),
                'checklist' => $attributes['checklist'],
                'notes' => $attributes['notes'] ?? null,
            ])->load(['submittedBy', 'confirmedBy', 'attachments.uploadedBy']);
        });
    }

    public function confirm(RentalHandover $handover, Rental $rental, User $actor, ?string $notes = null): RentalHandover
    {
        return DB::transaction(function () use ($handover, $rental, $actor, $notes): RentalHandover {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedHandover = RentalHandover::query()->lockForUpdate()->findOrFail($handover->id);

            if ($lockedHandover->status !== 'pending_confirmation') {
                throw new ConflictHttpException('Only a pending handover can be confirmed.');
            }

            $submitterIsTenant = $lockedHandover->submitted_by_user_id === $lockedRental->tenant_id;
            $actorIsTenant = $actor->id === $lockedRental->tenant_id;

            if ($submitterIsTenant === $actorIsTenant) {
                throw new ConflictHttpException('The other rental party must confirm this handover.');
            }

            $newRentalStatus = $lockedHandover->type === 'check-in' ? 'active' : 'completed';
            $rentalTimestamp = $lockedHandover->type === 'check-in' ? 'checked_in_at' : 'checked_out_at';

            $lockedHandover->forceFill([
                'status' => 'confirmed',
                'confirmed_by_user_id' => $actor->id,
                'confirmation_notes' => $notes,
                'confirmed_at' => now(),
            ])->save();

            $lockedRental->forceFill([
                'status' => $newRentalStatus,
                $rentalTimestamp => now(),
            ])->save();

            if ($lockedHandover->type === 'check-out') {
                $booking = Booking::query()->lockForUpdate()->findOrFail($lockedRental->booking_id);
                $booking->forceFill(['occupancy_released_at' => now()])->save();

                $property = Property::withTrashed()->lockForUpdate()->findOrFail($lockedRental->property_id);
                $hasRoomInventory = $property->rooms()->exists();

                if ($hasRoomInventory) {
                    $activeRooms = $property->rooms()->where('is_active', true);
                    $capacity = (int) (clone $activeRooms)->sum('beds_count');
                    $occupied = (int) $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->whereIn('room_id', (clone $activeRooms)->select('id'))
                        ->sum('beds_count');

                    $property->forceFill([
                        'availability_status' => $capacity > $occupied ? 'available' : 'rented',
                    ])->save();
                } else {
                    $capacity = $property->capacity ?? ($property->property_type === 'tenant' ? 1 : null);
                    $occupied = (int) $property->bookings()
                        ->where('status', 'approved')
                        ->whereNull('occupancy_released_at')
                        ->sum('beds_count');

                    if ($capacity !== null) {
                        $property->forceFill([
                            'availability_status' => $occupied < (int) $capacity ? 'available' : 'rented',
                        ])->save();
                    }
                }
            }

            return $lockedHandover->load(['submittedBy', 'confirmedBy', 'attachments.uploadedBy']);
        });
    }

    public function dispute(RentalHandover $handover, Rental $rental, User $actor, string $reason): RentalHandover
    {
        return DB::transaction(function () use ($handover, $rental, $actor, $reason): RentalHandover {
            Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedHandover = RentalHandover::query()->lockForUpdate()->findOrFail($handover->id);

            if ($lockedHandover->status !== 'pending_confirmation') {
                throw new ConflictHttpException('Only a pending handover can be disputed.');
            }

            $submitterIsTenant = $lockedHandover->submitted_by_user_id === $rental->tenant_id;
            $actorIsTenant = $actor->id === $rental->tenant_id;

            if ($submitterIsTenant === $actorIsTenant) {
                throw new ConflictHttpException('The other rental party must raise a dispute.');
            }

            $lockedHandover->forceFill([
                'status' => 'disputed',
                'confirmed_by_user_id' => $actor->id,
                'dispute_reason' => $reason,
                'disputed_at' => now(),
            ])->save();

            return $lockedHandover->load(['submittedBy', 'confirmedBy', 'attachments.uploadedBy']);
        });
    }

    /**
     * The original submitter may revise a disputed record; the other party
     * must review it again. Existing attachment evidence remains attached.
     *
     * @param  array{checklist: array<string, mixed>, notes?: string|null}  $attributes
     */
    public function revise(RentalHandover $handover, Rental $rental, User $actor, array $attributes): RentalHandover
    {
        return DB::transaction(function () use ($handover, $rental, $actor, $attributes): RentalHandover {
            Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedHandover = RentalHandover::query()->lockForUpdate()->findOrFail($handover->id);

            if ($lockedHandover->status !== 'disputed' || $lockedHandover->submitted_by_user_id !== $actor->id) {
                throw new ConflictHttpException('Only the original submitter can revise a disputed handover.');
            }

            $lockedHandover->forceFill([
                'status' => 'pending_confirmation',
                'checklist' => $attributes['checklist'],
                'notes' => $attributes['notes'] ?? null,
                'confirmed_by_user_id' => null,
                'confirmation_notes' => null,
                'dispute_reason' => null,
                'confirmed_at' => null,
                'disputed_at' => null,
            ])->save();

            return $lockedHandover->load(['submittedBy', 'confirmedBy', 'attachments.uploadedBy']);
        });
    }
}
