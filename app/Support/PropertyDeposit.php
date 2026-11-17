<?php

namespace App\Support;

use App\Models\Property;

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

        if (array_key_exists('amount', $configuration) || array_key_exists('terms', $configuration)) {
            $attributes['deposit_is_offer'] = true;
        }

        return $attributes;
    }

    /**
     * Normalize current and historical booking snapshots to the public API contract.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array{amount: float|null, currency: string, terms: string|null, is_offer: bool}
     */
    public static function normalizeSnapshot(?array $snapshot): array
    {
        $amount = $snapshot['amount'] ?? null;
        $terms = $snapshot['terms'] ?? null;

        return [
            'amount' => is_numeric($amount) ? round((float) $amount, 2) : null,
            'currency' => 'EGP',
            'terms' => is_string($terms) && trim($terms) !== ''
                ? trim($terms)
                : null,
            'is_offer' => (bool) ($snapshot['is_offer'] ?? false),
        ];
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
}
