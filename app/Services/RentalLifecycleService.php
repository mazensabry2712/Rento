<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Rental;
use App\Models\User;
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
}
