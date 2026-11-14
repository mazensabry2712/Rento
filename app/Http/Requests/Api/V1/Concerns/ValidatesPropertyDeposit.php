<?php

namespace App\\Http\\Requests\\Api\\V1\\Concerns;

trait ValidatesPropertyDeposit
{
    /**
     * @return array<string, array<mixed>|string>
     */
    protected function propertyDepositRules(bool $amountRequired): array
    {
        return [
            'deposit' => [
                $amountRequired ? 'required' : 'sometimes',
                'array:amount,terms',
            ],
            'deposit.amount' => [
                $amountRequired ? 'required' : 'sometimes',
                'numeric',
                'gt:0',
                'decimal:0,2',
                'max:99999999',
            ],
            'deposit.terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
