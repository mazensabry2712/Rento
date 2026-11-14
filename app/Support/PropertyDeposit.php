<?php

namespace App\\Support;

use App\\Models\\Property;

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

        return $attributes;
    }

    /**
     * Build the simple deposit representation used by property and booking APIs.
     *
     * @return array{amount: float|null, currency: string, terms: string|null}
     */
    public static function snapshot(Property $property): array
    {
        return [
            'amount' => $property->deposit_amount === null
                ? null
                : (float) $property->deposit_amount,
            'currency' => 'EGP',
            'terms' => $property->deposit_terms,
        ];
    }
}
