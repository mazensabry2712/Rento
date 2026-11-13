<?php

namespace App\Support;

final class RentoBrand
{
    /**
     * Replace legacy product names in user-facing text with the current brand.
     */
    public static function text(string $value): string
    {
        return str_ireplace(
            ['سمسارك', 'SEMSARK', 'SMS Ark', 'SMSARK'],
            'RENTO',
            $value,
        );
    }

    /**
     * Normalize every string in notification data, including nested payloads.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function values(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $values[$key] = self::text($value);
            } elseif (is_array($value)) {
                $values[$key] = self::values($value);
            }
        }

        return $values;
    }
}
