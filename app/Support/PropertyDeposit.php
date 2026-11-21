<?php

namespace App\Support;

use App\Models\Property;
use App\Models\PropertyRoom;
use Illuminate\Validation\ValidationException;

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
            $attributes['deposit_amount'] = $configuration['amount'] === null
                ? null
                : round((float) $configuration['amount'], 2);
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
     * Calculate the maximum per-bed deposit without exceeding the monthly rent
     * for an exclusive whole-room booking.
     */
    public static function maximumPerBedAmount(
        float $monthlyPrice,
        string $pricingUnit,
        int $bedsCount,
        float $wholeRoomDiscountPercent = 0.0,
    ): float {
        $bedsCount = max(1, $bedsCount);
        $discountPercent = $pricingUnit === 'bed'
            ? max(0.0, min(100.0, $wholeRoomDiscountPercent))
            : 0.0;

        $wholeRoomRent = $pricingUnit === 'bed'
            ? round($monthlyPrice * $bedsCount * (1 - $discountPercent / 100), 2)
            : round($monthlyPrice, 2);

        // Round down to cents so multiplying the per-bed cap can never exceed
        // the full monthly room rent because of fractional-cent division.
        return ((int) floor((($wholeRoomRent / $bedsCount) + 0.0000001) * 100)) / 100;
    }

    /**
     * Reject a room deposit above one month of the applicable rent.
     *
     * When a room is priced as a whole, its monthly rent is divided evenly
     * across its physical beds. For bed-priced rooms, a whole-room discount
     * is included in the cap so the deposit cannot exceed the discounted
     * monthly rent when all beds are booked together.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function assertPerBedAmountWithinRent(
        array $attributes,
        ?PropertyRoom $currentRoom = null,
    ): void {
        $amount = array_key_exists('deposit_per_bed_amount', $attributes)
            ? $attributes['deposit_per_bed_amount']
            : $currentRoom?->deposit_per_bed_amount;

        if ($amount === null) {
            return;
        }

        $monthlyPrice = (float) ($attributes['monthly_price'] ?? $currentRoom?->monthly_price ?? 0);
        $pricingUnit = (string) ($attributes['pricing_unit'] ?? $currentRoom?->pricing_unit ?? 'bed');
        $bedsCount = (int) ($attributes['beds_count'] ?? $currentRoom?->beds_count ?? 1);
        $discountPercent = (float) (
            $attributes['whole_room_discount_percent']
            ?? $currentRoom?->whole_room_discount_percent
            ?? 0
        );

        if ($monthlyPrice <= 0 || $bedsCount <= 0) {
            return;
        }

        $maximum = self::maximumPerBedAmount(
            $monthlyPrice,
            $pricingUnit,
            $bedsCount,
            $discountPercent,
        );

        if (round((float) $amount, 2) > $maximum) {
            throw ValidationException::withMessages([
                'deposit_per_bed_amount' => [
                    'The per-bed deposit cannot exceed one month of the applicable rent. Maximum allowed: '
                    .number_format($maximum, 2, '.', '').' EGP.',
                ],
            ]);
        }
    }

    /**
     * Build the simple deposit representation used by property and booking APIs.
     *
     * @return array{amount: float|null, currency: string, terms: string|null, is_offer: bool}
     */
    public static function snapshot(Property $property, ?float $defaultRentAmount = null): array
    {
        $rentAmount = $defaultRentAmount !== null
            ? round($defaultRentAmount, 2)
            : ($property->monthly_price === null ? null : round((float) $property->monthly_price, 2));
        $configuredAmount = $property->deposit_is_offer
            ? ($property->deposit_amount === null ? null : round((float) $property->deposit_amount, 2))
            : $rentAmount;

        return [
            'amount' => $configuredAmount === null || $rentAmount === null
                ? null
                : min(max(0, $configuredAmount), max(0, $rentAmount)),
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
