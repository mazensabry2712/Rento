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
        if (
            ! is_array($configuration)
            || ! filter_var($configuration['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ) {
            return [
                'deposit_enabled' => false,
                'deposit_calculation_type' => null,
                'deposit_value' => null,
                'deposit_basis' => null,
                'deposit_installments' => null,
                'deposit_refundable' => true,
                'deposit_terms' => null,
            ];
        }

        $installments = $configuration['installments'] ?? [
            ['label' => 'دفعة واحدة', 'percentage' => 100],
        ];

        return [
            'deposit_enabled' => true,
            'deposit_calculation_type' => $configuration['calculation_type'],
            'deposit_value' => round((float) $configuration['value'], 2),
            'deposit_basis' => $configuration['basis'],
            'deposit_installments' => array_values(array_map(
                fn (array $installment): array => [
                    'label' => trim((string) $installment['label']),
                    'percentage' => round((float) $installment['percentage'], 2),
                ],
                $installments,
            )),
            'deposit_refundable' => (bool) ($configuration['refundable'] ?? true),
            'deposit_terms' => $configuration['terms'] ?? null,
        ];
    }

    /**
     * Build a calculated public or booking-time representation of a deposit.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Property $property): array
    {
        if (! $property->deposit_enabled) {
            return [
                'enabled' => false,
                'calculation_type' => null,
                'value' => null,
                'value_unit' => null,
                'basis' => null,
                'amount' => null,
                'currency' => 'EGP',
                'refundable' => null,
                'terms' => null,
                'installments' => [],
            ];
        }

        $calculationType = (string) $property->deposit_calculation_type;
        $value = round((float) $property->deposit_value, 2);
        $amount = $calculationType === 'percentage'
            ? round(((float) $property->monthly_price * $value) / 100, 2)
            : $value;

        $installments = $property->deposit_installments ?? [];

        if ($installments === []) {
            $installments = [
                ['label' => 'دفعة واحدة', 'percentage' => 100],
            ];
        }

        $allocatedAmount = 0.0;
        $cumulativePercentage = 0.0;
        $lastInstallmentIndex = count($installments) - 1;
        $calculatedInstallments = [];

        foreach (array_values($installments) as $index => $installment) {
            $percentage = round((float) $installment['percentage'], 2);
            $cumulativePercentage = round($cumulativePercentage + $percentage, 2);

            // Round cumulative totals, then allocate only the difference.
            // This prevents repeated per-installment rounding from creating
            // a negative final installment for small deposit amounts.
            $cumulativeAmount = $index === $lastInstallmentIndex
                ? $amount
                : round(($amount * $cumulativePercentage) / 100, 2);

            $installmentAmount = max(
                0.0,
                round($cumulativeAmount - $allocatedAmount, 2),
            );

            $allocatedAmount = round($allocatedAmount + $installmentAmount, 2);

            $calculatedInstallments[] = [
                'label' => (string) $installment['label'],
                'percentage' => $percentage,
                'amount' => $installmentAmount,
            ];
        }

        return [
            'enabled' => true,
            'calculation_type' => $calculationType,
            'value' => $value,
            'value_unit' => $calculationType === 'percentage' ? 'percentage' : 'EGP',
            'basis' => $property->deposit_basis,
            'amount' => $amount,
            'currency' => 'EGP',
            'refundable' => (bool) $property->deposit_refundable,
            'terms' => $property->deposit_terms,
            'installments' => $calculatedInstallments,
        ];
    }
}
