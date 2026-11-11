<?php

namespace App\Support;

final class EgyptLocationLabels
{
    public static function governorate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        foreach (config('rento.lookups.governorates', []) as $governorate) {
            if (($governorate['value'] ?? null) === $value || ($governorate['label'] ?? null) === $value) {
                return $governorate['label'] ?? $value;
            }
        }

        return $value;
    }

    public static function city(?string $governorate, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if ($governorate === null || $governorate === '') {
            return $value;
        }

        $governorateValue = $governorate;

        foreach (config('rento.lookups.governorates', []) as $item) {
            if (($item['label'] ?? null) === $governorate) {
                $governorateValue = $item['value'] ?? $governorate;
                break;
            }
        }

        foreach (config('egypt_cities.'.$governorateValue, []) as $city) {
            if (($city['value'] ?? null) === $value || ($city['label'] ?? null) === $value) {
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
