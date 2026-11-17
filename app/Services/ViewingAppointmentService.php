<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Property;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Models\ViewingAppointmentReschedule;
use App\Models\ViewingSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ViewingAppointmentService
{
    /**
     * Create an explicit owner-defined viewing window. No global working hours
     * or fixed duration are imposed; the property manager supplies both ends.
     *
     * @param  array{starts_at: string, ends_at: string}  $data
     */
    public function createSlot(Property $property, User $actor, array $data): ViewingSlot
    {
        return DB::transaction(function () use ($property, $actor, $data): ViewingSlot {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $this->ensurePropertyCanBeViewed($lockedProperty);

            $startsAt = Carbon::parse($data['starts_at']);
            $endsAt = Carbon::parse($data['ends_at']);
            $this->ensureFutureWindow($startsAt, $endsAt);

            $this->ensureNoOpenSlotOverlap($lockedProperty->id, $startsAt, $endsAt);

            return ViewingSlot::query()->create([
                'property_id' => $lockedProperty->id,
                'created_by_user_id' => $actor->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => 'open',
            ]);
        });
    }

    /**
     * Update a future, unreserved slot or close it. Closed slots are retained
     * as history and can be reopened only if they still do not overlap.
     *
     * @param  array{starts_at?: string, ends_at?: string, status?: string}  $data
     */
    public function updateSlot(ViewingSlot $slot, array $data): ViewingSlot
    {
        return DB::transaction(function () use ($slot, $data): ViewingSlot {
            $property = Property::query()->lockForUpdate()->findOrFail($slot->property_id);
            $record = ViewingSlot::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($slot->id);

            if ($record->starts_at->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('A viewing slot cannot be changed after it has started.');
            }

            if ($this->slotHasActiveReservation($record->id)) {
                throw new ConflictHttpException('A slot with a pending or confirmed appointment cannot be changed.');
            }

            $startsAt = isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : $record->starts_at;
            $endsAt = isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : $record->ends_at;
            $status = $data['status'] ?? $record->status;
            $this->ensureFutureWindow($startsAt, $endsAt);

            if ($status === 'open') {
                $this->ensurePropertyCanBeViewed($property);
                $this->ensureNoOpenSlotOverlap($property->id, $startsAt, $endsAt, $record->id);
            }

            $record->forceFill([
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => $status,
            ])->save();

            return $record->refresh();
        });
    }

    /**
     * A requester can hold one active viewing request per property. Pending
     * and confirmed appointments both reserve the selected time window.
     */
    public function requestAppointment(ViewingSlot $slot, User $requester, ?string $notes = null): ViewingAppointment
    {
        return DB::transaction(function () use ($slot, $requester, $notes): ViewingAppointment {
            $property = Property::query()
                ->visibleTo($requester)
                ->activeCompany()
                ->where('status', 'approved')
                ->where('is_approved', true)
                ->where('is_hidden', false)
                ->where('availability_status', 'available')
                ->lockForUpdate()
                ->findOrFail($slot->property_id);

            $this->ensureRequesterAudience($property, $requester);

            if ((int) $property->user_id === (int) $requester->id) {
                throw new ConflictHttpException('You cannot request a viewing for your own listing.');
            }

            $lockedSlot = ViewingSlot::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($slot->id);

            if ($lockedSlot->status !== 'open' || $lockedSlot->starts_at->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('This viewing slot is no longer available.');
            }

            if ($this->slotHasActiveReservation($lockedSlot->id)
                || $this->hasOverlappingAppointment($lockedSlot)) {
                throw new ConflictHttpException('This viewing time has already been requested.');
            }

            $alreadyRequested = ViewingAppointment::query()
                ->where('property_id', $property->id)
                ->where('requester_id', $requester->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            if ($alreadyRequested) {
                throw new ConflictHttpException('You already have a pending or confirmed viewing for this property.');
            }

            return ViewingAppointment::query()->create([
                'viewing_slot_id' => $lockedSlot->id,
                'property_id' => $property->id,
                'requester_id' => $requester->id,
                'status' => 'pending',
                'notes' => $notes,
            ]);
        });
    }

    public function decideAppointment(ViewingAppointment $appointment, User $actor, bool $approve): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $actor, $approve): ViewingAppointment {
            $property = Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            if ($record->status !== 'pending') {
                throw new ConflictHttpException('Only pending viewing requests can be approved or rejected.');
            }

            $slot = ViewingSlot::query()->whereKey($record->viewing_slot_id)->lockForUpdate()->firstOrFail();

            if ($approve) {
                $this->ensurePropertyCanBeViewed($property);

                if ($slot->status !== 'open' || $slot->starts_at->lessThanOrEqualTo(now())
                    || $this->slotHasActiveReservation($slot->id, $record->id)
                    || $this->hasOverlappingAppointment($slot, $record->id)) {
                    throw new ConflictHttpException('This viewing time is no longer available.');
                }
            }

            $record->forceFill([
                'status' => $approve ? 'confirmed' : 'rejected',
                'decided_by_user_id' => $actor->id,
                'decided_at' => now(),
            ])->save();

            return $record->refresh();
        });
    }

    public function cancelByRequester(ViewingAppointment $appointment, User $requester): ViewingAppointment
    {
        return $this->cancel($appointment, $requester, false);
    }

    public function cancelByManager(ViewingAppointment $appointment, User $manager): ViewingAppointment
    {
        return $this->cancel($appointment, $manager, true);
    }

    private function cancel(ViewingAppointment $appointment, User $actor, bool $manager): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $actor, $manager): ViewingAppointment {
            Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $manager && (int) $record->requester_id !== (int) $actor->id) {
                abort(404);
            }

            if (! in_array($record->status, ['pending', 'confirmed'], true)) {
                throw new ConflictHttpException('Only pending or confirmed viewing appointments can be cancelled.');
            }

            $slot = ViewingSlot::query()->findOrFail($record->viewing_slot_id);
            if ($slot->starts_at->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('A viewing appointment cannot be cancelled after its start time.');
            }

            $record->forceFill([
                'status' => 'cancelled',
                'cancelled_by_user_id' => $actor->id,
                'cancelled_at' => now(),
            ])->save();

            ViewingAppointmentReschedule::query()
                ->where('viewing_appointment_id', $record->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            return $record->refresh();
        });
    }

    public function requestReschedule(
        ViewingAppointment $appointment,
        User $requester,
        ViewingSlot $targetSlot,
        ?string $notes = null,
    ): ViewingAppointmentReschedule {
        return DB::transaction(function () use ($appointment, $requester, $targetSlot, $notes): ViewingAppointmentReschedule {
            $property = Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()
                ->where('requester_id', $requester->id)
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->status !== 'confirmed') {
                throw new ConflictHttpException('Only a confirmed appointment can be rescheduled.');
            }

            $this->ensurePropertyCanBeViewed($property);

            $currentSlot = ViewingSlot::query()->findOrFail($record->viewing_slot_id);
            if ($currentSlot->starts_at->lessThanOrEqualTo(now())) {
                throw new ConflictHttpException('An appointment cannot be rescheduled after its start time.');
            }

            $slot = ViewingSlot::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($targetSlot->id);

            if ($slot->id === $currentSlot->id
                || $slot->status !== 'open'
                || $slot->starts_at->lessThanOrEqualTo(now())
                || $this->slotHasActiveReservation($slot->id, $record->id)
                || $this->hasOverlappingAppointment($slot, $record->id)) {
                throw new ConflictHttpException('The requested replacement viewing time is not available.');
            }

            $hasPendingRequest = ViewingAppointmentReschedule::query()
                ->where('viewing_appointment_id', $record->id)
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingRequest) {
                throw new ConflictHttpException('A reschedule request is already awaiting a decision.');
            }

            return ViewingAppointmentReschedule::query()->create([
                'viewing_appointment_id' => $record->id,
                'requested_slot_id' => $slot->id,
                'requested_by_user_id' => $requester->id,
                'status' => 'pending',
                'notes' => $notes,
            ]);
        });
    }

    public function resolveReschedule(
        ViewingAppointment $appointment,
        ViewingAppointmentReschedule $reschedule,
        User $manager,
        bool $approve,
    ): ViewingAppointment {
        return DB::transaction(function () use ($appointment, $reschedule, $manager, $approve): ViewingAppointment {
            $property = Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($appointment->id);
            $change = ViewingAppointmentReschedule::query()
                ->where('viewing_appointment_id', $record->id)
                ->lockForUpdate()
                ->findOrFail($reschedule->id);

            if ($record->status !== 'confirmed' || $change->status !== 'pending') {
                throw new ConflictHttpException('Only a pending reschedule for a confirmed appointment can be decided.');
            }

            if ($approve) {
                $this->ensurePropertyCanBeViewed($property);
                $slot = ViewingSlot::query()->lockForUpdate()->findOrFail($change->requested_slot_id);

                if ($slot->status !== 'open' || $slot->starts_at->lessThanOrEqualTo(now())
                    || $this->slotHasActiveReservation($slot->id, $record->id, $change->id)
                    || $this->hasOverlappingAppointment($slot, $record->id)) {
                    throw new ConflictHttpException('The requested replacement viewing time is no longer available.');
                }

                $record->forceFill(['viewing_slot_id' => $slot->id])->save();
            }

            $change->forceFill([
                'status' => $approve ? 'approved' : 'rejected',
                'decided_by_user_id' => $manager->id,
                'decided_at' => now(),
            ])->save();

            return $record->refresh();
        });
    }

    public function cancelReschedule(
        ViewingAppointment $appointment,
        ViewingAppointmentReschedule $reschedule,
        User $requester,
    ): ViewingAppointmentReschedule {
        return DB::transaction(function () use ($appointment, $reschedule, $requester): ViewingAppointmentReschedule {
            Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()
                ->where('requester_id', $requester->id)
                ->lockForUpdate()
                ->findOrFail($appointment->id);
            $change = ViewingAppointmentReschedule::query()
                ->where('viewing_appointment_id', $record->id)
                ->lockForUpdate()
                ->findOrFail($reschedule->id);

            if ($change->status !== 'pending') {
                throw new ConflictHttpException('Only a pending reschedule request can be cancelled.');
            }

            $change->forceFill([
                'status' => 'cancelled',
                'decided_at' => now(),
            ])->save();

            return $change->refresh();
        });
    }

    public function complete(ViewingAppointment $appointment, User $manager): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $manager): ViewingAppointment {
            Property::query()->lockForUpdate()->findOrFail($appointment->property_id);
            $record = ViewingAppointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($record->status !== 'confirmed') {
                throw new ConflictHttpException('Only confirmed appointments can be completed.');
            }

            $slot = ViewingSlot::query()->findOrFail($record->viewing_slot_id);
            if ($slot->ends_at->isFuture()) {
                throw new ConflictHttpException('A viewing cannot be completed before its scheduled end time.');
            }

            $record->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'decided_by_user_id' => $manager->id,
                'decided_at' => now(),
            ])->save();

            return $record->refresh();
        });
    }

    private function ensurePropertyCanBeViewed(Property $property): void
    {
        if ($property->trashed()
            || $property->status !== 'approved'
            || ! $property->is_approved
            || $property->is_hidden
            || $property->availability_status !== 'available') {
            throw new ConflictHttpException('Only active, approved and available properties can receive viewing slots.');
        }

        if ($property->company_id !== null
            && $property->company?->status !== 'active') {
            throw new ConflictHttpException('This property workspace is not active.');
        }
    }

    private function ensureRequesterAudience(Property $property, User $requester): void
    {
        if ($property->property_type === 'student') {
            if ($requester->role !== UserRole::Student || ! in_array($requester->gender, ['male', 'female'], true)) {
                abort(404);
            }

            $expectedHousingType = $requester->gender === 'male' ? 'boys' : 'girls';
            abort_unless($property->housing_type === $expectedHousingType, 404);
        } elseif (! in_array($requester->role, [UserRole::Student, UserRole::Tenant], true)) {
            abort(404);
        }
    }

    private function ensureFutureWindow(Carbon $startsAt, Carbon $endsAt): void
    {
        if ($startsAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'starts_at' => ['The viewing slot must start in the future.'],
            ]);
        }

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => ['The viewing slot must end after it starts.'],
            ]);
        }
    }

    private function ensureNoOpenSlotOverlap(
        int $propertyId,
        Carbon $startsAt,
        Carbon $endsAt,
        ?int $exceptSlotId = null,
    ): void {
        $overlap = ViewingSlot::query()
            ->where('property_id', $propertyId)
            ->where('status', 'open')
            ->when($exceptSlotId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptSlotId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($overlap) {
            throw new ConflictHttpException('Viewing slots for one property cannot overlap.');
        }
    }

    private function slotHasActiveReservation(
        int $slotId,
        ?int $exceptAppointmentId = null,
        ?int $exceptRescheduleId = null,
    ): bool {
        $appointmentReserved = ViewingAppointment::query()
            ->where('viewing_slot_id', $slotId)
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($exceptAppointmentId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptAppointmentId))
            ->exists();

        if ($appointmentReserved) {
            return true;
        }

        return ViewingAppointmentReschedule::query()
            ->where('requested_slot_id', $slotId)
            ->where('status', 'pending')
            ->when($exceptRescheduleId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptRescheduleId))
            ->when($exceptAppointmentId !== null, fn (Builder $query) => $query->where('viewing_appointment_id', '<>', $exceptAppointmentId))
            ->exists();
    }

    private function hasOverlappingAppointment(
        ViewingSlot $slot,
        ?int $exceptAppointmentId = null,
    ): bool {
        $appointments = ViewingAppointment::query()
            ->where('property_id', $slot->property_id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($exceptAppointmentId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptAppointmentId))
            ->whereHas('slot', fn (Builder $query) => $query
                ->where('starts_at', '<', $slot->ends_at)
                ->where('ends_at', '>', $slot->starts_at));

        if ($appointments->exists()) {
            return true;
        }

        return ViewingAppointmentReschedule::query()
            ->where('status', 'pending')
            ->whereHas('requestedSlot', fn (Builder $query) => $query
                ->where('property_id', $slot->property_id)
                ->where('starts_at', '<', $slot->ends_at)
                ->where('ends_at', '>', $slot->starts_at))
            ->whereHas('appointment', fn (Builder $query) => $query
                ->where('status', 'confirmed')
                ->when($exceptAppointmentId !== null, fn (Builder $nested) => $nested->where('id', '<>', $exceptAppointmentId)))
            ->exists();
    }
}
