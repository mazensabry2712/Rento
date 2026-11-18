<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Property;
use App\Models\Rental;
use App\Models\RentalCancellationRequest;
use App\Models\RentalRenewalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RentalLifecycleService
{
    /**
     * Create a proposal only from an approved booking. The renter must accept
     * it before the separate Rental record becomes confirmed.
     *
     * @param  array{starts_on: string, ends_on?: string|null, notes?: string|null}  $attributes
     */
    public function propose(Booking $booking, User $actor, array $attributes): Rental
    {
        if ($booking->status !== 'approved') {
            throw new ConflictHttpException('Only an approved booking can start a rental proposal.');
        }

        if ($booking->occupancy_released_at !== null) {
            throw new ConflictHttpException('This booking has already released its occupancy. Create a new booking to start another rental.');
        }

        if ($booking->rentals()->whereIn('status', ['pending_confirmation', 'confirmed', 'active', 'completed'])->exists()) {
            throw new ConflictHttpException('An open or confirmed rental already exists for this booking.');
        }

        $property = $booking->property()->firstOrFail();
        $rentSnapshot = $booking->rent_snapshot;

        if (! is_array($rentSnapshot)) {
            $rentSnapshot = [
                'amount' => (float) $property->monthly_price,
                'currency' => 'EGP',
                'pricing_unit' => 'property',
                'unit_price' => (float) $property->monthly_price,
                'beds_count' => (int) ($booking->beds_count ?: 1),
                'room_name' => null,
            ];
        }

        return Rental::query()->create([
            'booking_id' => $booking->id,
            'property_id' => $booking->property_id,
            'tenant_id' => $booking->tenant_id,
            'created_by_user_id' => $actor->id,
            'status' => 'pending_confirmation',
            'starts_on' => $attributes['starts_on'],
            'ends_on' => $attributes['ends_on'] ?? null,
            'rent_snapshot' => $rentSnapshot,
            'deposit_snapshot' => $booking->deposit_snapshot,
            'notes' => $attributes['notes'] ?? null,
        ]);
    }

    public function requestCancellation(
        Rental $rental,
        User $actor,
        string $reason,
        bool $actorIsOwnerSide,
    ): RentalCancellationRequest {
        return DB::transaction(function () use ($rental, $actor, $reason, $actorIsOwnerSide): RentalCancellationRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $this->assertRentalPartySide($lockedRental, $actor, $actorIsOwnerSide);

            if ($lockedRental->status !== 'confirmed' || $lockedRental->checked_in_at !== null
                || $lockedRental->handovers()->where('type', 'check-in')->exists()) {
                throw new ConflictHttpException('A confirmed rental can only be cancelled before check-in starts.');
            }

            if ($lockedRental->cancellationRequests()->where('status', 'pending')->exists()) {
                throw new ConflictHttpException('A cancellation request is already awaiting the other party.');
            }

            if ($lockedRental->renewalRequests()->where('status', 'pending')->exists()) {
                throw new ConflictHttpException('Withdraw or resolve the pending renewal request before requesting cancellation.');
            }

            return $lockedRental->cancellationRequests()->create([
                'requested_by_user_id' => $actor->id,
                'status' => 'pending',
                'reason' => $reason,
            ])->load(['requestedBy', 'respondedBy']);
        });
    }

    public function respondToCancellation(
        Rental $rental,
        RentalCancellationRequest $cancellationRequest,
        User $actor,
        bool $accept,
        ?string $notes,
        bool $actorIsOwnerSide,
    ): RentalCancellationRequest {
        return DB::transaction(function () use ($rental, $cancellationRequest, $actor, $accept, $notes, $actorIsOwnerSide): RentalCancellationRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedRequest = RentalCancellationRequest::query()
                ->where('rental_id', $lockedRental->id)
                ->lockForUpdate()
                ->findOrFail($cancellationRequest->id);

            if ($lockedRequest->status !== 'pending') {
                throw new ConflictHttpException('Only a pending cancellation request can be answered.');
            }

            $requesterIsTenant = (int) $lockedRequest->requested_by_user_id === (int) $lockedRental->tenant_id;
            if ($requesterIsTenant !== $actorIsOwnerSide) {
                throw new AccessDeniedHttpException('The other rental party must respond to this cancellation request.');
            }

            if ($lockedRental->status !== 'confirmed' || $lockedRental->checked_in_at !== null
                || $lockedRental->handovers()->where('type', 'check-in')->exists()) {
                throw new ConflictHttpException('This rental can no longer be cancelled through a pre-check-in request.');
            }

            $lockedRequest->forceFill([
                'status' => $accept ? 'accepted' : 'declined',
                'responded_by_user_id' => $actor->id,
                'response_notes' => $notes,
                'responded_at' => now(),
            ])->save();

            if ($accept) {
                $lockedRental->forceFill([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ])->save();

                $this->releaseOccupancyForRental($lockedRental);
            }

            return $lockedRequest->load(['requestedBy', 'respondedBy']);
        });
    }

    public function withdrawCancellation(
        Rental $rental,
        RentalCancellationRequest $cancellationRequest,
        User $actor,
    ): RentalCancellationRequest {
        return DB::transaction(function () use ($rental, $cancellationRequest, $actor): RentalCancellationRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedRequest = RentalCancellationRequest::query()
                ->where('rental_id', $lockedRental->id)
                ->lockForUpdate()
                ->findOrFail($cancellationRequest->id);

            if ($lockedRequest->status !== 'pending' || (int) $lockedRequest->requested_by_user_id !== (int) $actor->id) {
                throw new ConflictHttpException('Only the original requester can withdraw a pending cancellation request.');
            }

            $lockedRequest->forceFill([
                'status' => 'withdrawn',
                'withdrawn_at' => now(),
            ])->save();

            return $lockedRequest->load(['requestedBy', 'respondedBy']);
        });
    }

    public function proposeRenewal(
        Rental $rental,
        User $actor,
        string $newEndDate,
        ?string $notes,
        bool $actorIsOwnerSide,
    ): RentalRenewalRequest {
        return DB::transaction(function () use ($rental, $actor, $newEndDate, $notes, $actorIsOwnerSide): RentalRenewalRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $this->assertRentalPartySide($lockedRental, $actor, $actorIsOwnerSide);

            if (! $actorIsOwnerSide) {
                throw new AccessDeniedHttpException('Only the owner or authorized company staff can propose a rental extension.');
            }

            if ($lockedRental->status !== 'active' || $lockedRental->checked_out_at !== null) {
                throw new ConflictHttpException('Only an active rental can be extended.');
            }

            if ($lockedRental->ends_on === null || $lockedRental->ends_on->lt(today())) {
                throw new ConflictHttpException('A rental must have a future agreed end date before it can be extended.');
            }

            if ($newEndDate <= $lockedRental->ends_on->toDateString()) {
                throw new ConflictHttpException('The proposed end date must be later than the current agreed end date.');
            }

            if ($lockedRental->handovers()->where('type', 'check-out')->exists()) {
                throw new ConflictHttpException('A rental with a check-out handover cannot be extended.');
            }

            if ($lockedRental->renewalRequests()->where('status', 'pending')->exists()) {
                throw new ConflictHttpException('A renewal request is already awaiting the renter.');
            }

            if ($lockedRental->cancellationRequests()->where('status', 'pending')->exists()) {
                throw new ConflictHttpException('Resolve the pending cancellation request before proposing a renewal.');
            }

            return $lockedRental->renewalRequests()->create([
                'requested_by_user_id' => $actor->id,
                'status' => 'pending',
                'previous_ends_on' => $lockedRental->ends_on->toDateString(),
                'proposed_ends_on' => $newEndDate,
                'notes' => $notes,
            ])->load(['requestedBy', 'respondedBy']);
        });
    }

    public function respondToRenewal(
        Rental $rental,
        RentalRenewalRequest $renewalRequest,
        User $actor,
        bool $accept,
        ?string $notes,
        bool $actorIsOwnerSide,
    ): RentalRenewalRequest {
        return DB::transaction(function () use ($rental, $renewalRequest, $actor, $accept, $notes, $actorIsOwnerSide): RentalRenewalRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedRequest = RentalRenewalRequest::query()
                ->where('rental_id', $lockedRental->id)
                ->lockForUpdate()
                ->findOrFail($renewalRequest->id);

            if ($lockedRequest->status !== 'pending') {
                throw new ConflictHttpException('Only a pending renewal request can be answered.');
            }

            if ($actorIsOwnerSide || (int) $actor->id !== (int) $lockedRental->tenant_id
                || (int) $lockedRequest->requested_by_user_id === (int) $lockedRental->tenant_id) {
                throw new AccessDeniedHttpException('Only the renter can respond to an owner-side renewal proposal.');
            }

            if ($lockedRental->status !== 'active' || $lockedRental->checked_out_at !== null
                || $lockedRental->handovers()->where('type', 'check-out')->exists()) {
                throw new ConflictHttpException('This rental can no longer be renewed after check-out has started.');
            }

            if ($lockedRental->ends_on === null
                || $lockedRequest->previous_ends_on->toDateString() !== $lockedRental->ends_on->toDateString()) {
                throw new ConflictHttpException('The agreed end date changed after this renewal proposal was created.');
            }

            if ($accept && $lockedRequest->proposed_ends_on->lt(today())) {
                throw new ConflictHttpException('The proposed extension end date has passed and can no longer be accepted.');
            }

            $lockedRequest->forceFill([
                'status' => $accept ? 'accepted' : 'declined',
                'responded_by_user_id' => $actor->id,
                'response_notes' => $notes,
                'responded_at' => now(),
            ])->save();

            if ($accept) {
                $lockedRental->forceFill([
                    'ends_on' => $lockedRequest->proposed_ends_on->toDateString(),
                ])->save();
            }

            return $lockedRequest->load(['requestedBy', 'respondedBy']);
        });
    }

    public function withdrawRenewal(
        Rental $rental,
        RentalRenewalRequest $renewalRequest,
        User $actor,
    ): RentalRenewalRequest {
        return DB::transaction(function () use ($rental, $renewalRequest, $actor): RentalRenewalRequest {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $lockedRequest = RentalRenewalRequest::query()
                ->where('rental_id', $lockedRental->id)
                ->lockForUpdate()
                ->findOrFail($renewalRequest->id);

            if ($lockedRequest->status !== 'pending' || (int) $lockedRequest->requested_by_user_id !== (int) $actor->id) {
                throw new ConflictHttpException('Only the original requester can withdraw a pending renewal request.');
            }

            $lockedRequest->forceFill([
                'status' => 'withdrawn',
                'withdrawn_at' => now(),
            ])->save();

            return $lockedRequest->load(['requestedBy', 'respondedBy']);
        });
    }

    /**
     * Release an approved booking's occupied capacity. The caller must execute
     * this method inside the transaction that changes the Rental state.
     */
    public function releaseOccupancyForRental(Rental $rental): void
    {
        $booking = Booking::query()->lockForUpdate()->findOrFail($rental->booking_id);
        $booking->forceFill(['occupancy_released_at' => now()])->save();

        $property = Property::withTrashed()->lockForUpdate()->findOrFail($rental->property_id);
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

            return;
        }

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

    private function assertRentalPartySide(Rental $rental, User $actor, bool $actorIsOwnerSide): void
    {
        $actorIsTenant = (int) $rental->tenant_id === (int) $actor->id;

        if ($actorIsTenant === $actorIsOwnerSide) {
            throw new AccessDeniedHttpException('The account is not acting on the expected rental party.');
        }
    }
}
