<?php

namespace App\Support;

use App\Models\Property;
use App\Models\PropertyRoom;

final class PropertyDeposit
{
    /**
     * Convert the validated API deposit object into property attributes.
     *
     * @param  array<string, mixed>|null  $configuration
     * @return array<string, mixed>
     */
    public static function toAttributes(?array $configuration): array
    {
        if (! is_array($configuration)) {
            return [];
        }

        $attributes = [];

        if (array_key_exists('amount', $configuration)) {
            $attributes['deposit_amount'] = round((float) $configuration['amount'], 2);
        }

        if (array_key_exists('terms', $configuration)) {
            $attributes['deposit_terms'] = $configuration['terms'] === null
                ? null
                : trim((string) $configuration['terms']);
        }

        if (array_key_exists('amount', $configuration)) {
            $attributes['deposit_is_offer'] = true;
        }

        return $attributes;
    }

    /**
     * Normalize current and historical booking snapshots to the public API contract.
     * Per-bed snapshots include their calculation basis and selected bed count.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>
     */
    public static function normalizeSnapshot(?array $snapshot): array
    {
        $amount = $snapshot['amount'] ?? null;
        $terms = $snapshot['terms'] ?? null;

        $normalized = [
            'amount' => is_numeric($amount) ? round((float) $amount, 2) : null,
            'currency' => 'EGP',
            'terms' => is_string($terms) && trim($terms) !== ''
                ? trim($terms)
                : null,
            'is_offer' => (bool) ($snapshot['is_offer'] ?? false),
        ];

        if (($snapshot['basis'] ?? null) === 'per_bed') {
            $normalized['basis'] = 'per_bed';
            $normalized['per_bed_amount'] = is_numeric($snapshot['per_bed_amount'] ?? null)
                ? round((float) $snapshot['per_bed_amount'], 2)
                : null;
            $normalized['beds_count'] = max(0, (int) ($snapshot['beds_count'] ?? 0));
            $normalized['room_id'] = isset($snapshot['room_id']) ? (int) $snapshot['room_id'] : null;
        }

        return $normalized;
    }

    /**
     * Build the simple deposit representation used by property and booking APIs.
     *
     * @return array{amount: float|null, currency: string, terms: string|null, is_offer: bool}
     */
    public static function snapshot(Property $property, ?float $defaultRentAmount = null): array
    {
        return [
            'amount' => $property->deposit_is_offer
                ? ($property->deposit_amount === null ? null : (float) $property->deposit_amount)
                : round($defaultRentAmount ?? (float) $property->monthly_price, 2),
            'currency' => 'EGP',
            'terms' => $property->deposit_terms,
            'is_offer' => (bool) $property->deposit_is_offer,
        ];
    }

    /**
     * Snapshot the deposit selected for a room booking. A configured per-bed
     * amount replaces the property-level amount and is multiplied by the
     * concrete number of beds attached to this booking.
     *
     * @return array<string, mixed>
     */
    public static function forRoomBooking(
        Property $property,
        PropertyRoom $room,
        int $bedsCount,
        ?float $defaultRentAmount = null,
    ): array {
        $bedsCount = max(1, $bedsCount);
        $perBedAmount = $room->deposit_per_bed_amount;

        if ($perBedAmount !== null) {
            $perBedAmount = round((float) $perBedAmount, 2);

            return [
                'amount' => round($perBedAmount * $bedsCount, 2),
                'currency' => 'EGP',
                'terms' => filled($room->deposit_per_bed_terms)
                    ? trim((string) $room->deposit_per_bed_terms)
                    : $property->deposit_terms,
                'is_offer' => true,
                'basis' => 'per_bed',
                'per_bed_amount' => $perBedAmount,
                'beds_count' => $bedsCount,
                'room_id' => $room->id,
            ];
        }

        $snapshot = self::snapshot($property, $defaultRentAmount);

        if (filled($room->deposit_per_bed_terms)) {
            $snapshot['terms'] = trim((string) $room->deposit_per_bed_terms);
        }

        return $snapshot;
    }
}
