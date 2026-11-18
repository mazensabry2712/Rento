<?php

namespace App\Support;

final class EgyptLocationLabels
{
    public static function governorate(?string $value): ?string
    {
        $canonical = self::governorateValue($value);

        if ($canonical === null || $canonical === '') {
            return $canonical;
        }

        foreach (app(LookupCatalog::class)->governorates() as $governorate) {
            if (($governorate['value'] ?? null) === $canonical) {
                return $governorate['label'] ?? $value;
            }
        }

        return $value;
    }

    /**
     * Resolve either a canonical governorate value or its Arabic label.
     */
    public static function governorateValue(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        foreach (config('rento.lookups.governorates', []) as $governorate) {
            if (($governorate['value'] ?? null) === $value || ($governorate['label'] ?? null) === $value) {
                return $governorate['value'] ?? $value;
            }
        }

        return $value;
    }

    /**
     * Resolve either a canonical city value or its Arabic label for a governorate.
     */
    public static function cityValue(?string $governorate, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $governorateValue = self::governorateValue($governorate);

        if ($governorateValue === null || $governorateValue === '') {
            return $value;
        }

        foreach (config('egypt_cities.'.$governorateValue, []) as $city) {
            if (($city['value'] ?? null) === $value || ($city['label'] ?? null) === $value) {
                return $city['value'] ?? $value;
            }
        }

        return $value;
    }

    public static function city(?string $governorate, ?string $value): ?string
    {
        $canonicalGovernorate = self::governorateValue($governorate);
        $canonicalCity = self::cityValue($governorate, $value);

        if ($canonicalCity === null || $canonicalCity === '') {
            return $canonicalCity;
        }

        if ($canonicalGovernorate === null || $canonicalGovernorate === '') {
            return $value;
        }

        foreach (config('egypt_cities.'.$canonicalGovernorate, []) as $city) {
            if (($city['value'] ?? null) === $canonicalCity) {
                return $city['label'] ?? $value;
            }
        }

        return $value;
    }

    /**
     * Return Arabic display values alongside the unchanged canonical values
     * used by filters, form submissions, and database validation.
     *
     * @return array{
     *     governorate: string|null,
     *     governorate_value: string|null,
     *     city: string|null,
     *     city_value: string|null
     * }
     */
    public static function fields(?string $governorate, ?string $city): array
    {
        return [
            'governorate' => self::governorate($governorate),
            'governorate_value' => $governorate,
            'city' => self::city($governorate, $city),
            'city_value' => $city,
        ];
    }
}
