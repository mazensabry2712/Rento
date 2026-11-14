<?php

namespace App\Http\Requests\Api\V1\Concerns;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesPropertyDeposit
{
    /**
     * @return array<string, array<mixed>|string>
     */
    protected function propertyDepositRules(): array
    {
        return [
            'deposit' => ['sometimes', 'array:enabled,calculation_type,value,basis,installments,refundable,terms'],
            'deposit.enabled' => ['required_with:deposit', 'boolean'],
            'deposit.calculation_type' => [
                Rule::requiredIf(fn (): bool => $this->boolean('deposit.enabled')),
                'nullable',
                Rule::in(['fixed', 'percentage']),
            ],
            'deposit.value' => [
                Rule::requiredIf(fn (): bool => $this->boolean('deposit.enabled')),
                'nullable',
                'numeric',
                'gt:0',
                'decimal:0,2',
                'max:99999999',
            ],
            'deposit.basis' => [
                Rule::requiredIf(fn (): bool => $this->boolean('deposit.enabled')),
                'nullable',
                Rule::in(['property', 'per_person']),
            ],
            'deposit.installments' => ['sometimes', 'array', 'min:1', 'max:12'],
            'deposit.installments.*' => ['array:label,percentage'],
            'deposit.installments.*.label' => ['required', 'string', 'max:100'],
            'deposit.installments.*.percentage' => [
                'required',
                'numeric',
                'gt:0',
                'max:100',
                'decimal:0,2',
            ],
            'deposit.refundable' => ['sometimes', 'boolean'],
            'deposit.terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Validate cross-field deposit rules.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->any()) {
                    return;
                }

                $deposit = $this->input('deposit');

                if (! is_array($deposit) || ! $this->boolean('deposit.enabled')) {
                    return;
                }

                if (
                    ($deposit['calculation_type'] ?? null) === 'percentage'
                    && (float) ($deposit['value'] ?? 0) > 1000
                ) {
                    $validator->errors()->add(
                        'deposit.value',
                        'The deposit percentage may not exceed 1000%.',
                    );

                    return;
                }

                if (! array_key_exists('installments', $deposit)) {
                    return;
                }

                $totalPercentage = round(
                    array_sum(array_map(
                        fn (array $installment): float => (float) $installment['percentage'],
                        $deposit['installments'],
                    )),
                    2,
                );

                if (abs($totalPercentage - 100.0) > 0.001) {
                    $validator->errors()->add(
                        'deposit.installments',
                        'The deposit installment percentages must total exactly 100%.',
                    );
                }
            },
        ];
    }
}
