<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RentalHandoverService
{
    public function __construct(private readonly RentalLifecycleService $lifecycle) {}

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

                if ($lockedRental->cancellationRequests()->where('status', 'pending')->exists()) {
                    throw new ConflictHttpException('Resolve the pending cancellation request before check-in.');
                }
            } elseif ($type === 'check-out') {
                if ($lockedRental->status !== 'active') {
                    throw new ConflictHttpException('Check-out is available only after a confirmed check-in.');
                }

                if ($lockedRental->renewalRequests()->where('status', 'pending')->exists()) {
                    throw new ConflictHttpException('Withdraw or resolve the pending renewal proposal before check-out.');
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
                $this->lifecycle->releaseOccupancyForRental($lockedRental);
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
