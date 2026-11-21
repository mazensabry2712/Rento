<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Models\Company;
use App\Models\Property;
use Illuminate\Validation\Validator;

trait ValidatesPropertyDeposit
{
    /**
     * @return array<string, array<mixed>|string>
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $property = $this->propertyDepositValidationRecord();
            $monthlyPrice = $this->input('monthly_price', $property?->monthly_price);
            $deposit = $this->input('deposit');
            $hasExplicitAmount = is_array($deposit) && array_key_exists('amount', $deposit);

            $amount = $hasExplicitAmount
                ? $deposit['amount']
                : (($property?->deposit_is_offer ?? false) ? $property->deposit_amount : null);

            if (is_numeric($amount) && $monthlyPrice === null) {
                $validator->errors()->add(
                    'deposit.amount',
                    'Set the monthly rent before configuring a property-level deposit amount.',
                );
            } elseif (is_numeric($amount)
                && is_numeric($monthlyPrice)
                && (float) $amount > (float) $monthlyPrice) {
                $validator->errors()->add(
                    'deposit.amount',
                    'The deposit cannot exceed one month of the applicable monthly rent.',
                );
            }
        });
    }

    private function propertyDepositValidationRecord(): ?Property
    {
        $propertyId = $this->route('property');

        if (! is_numeric($propertyId) || $this->user() === null) {
            return null;
        }

        $query = Property::query()->whereKey((int) $propertyId);
        $company = $this->route('company');

        if ($company instanceof Company) {
            $query->where('company_id', $company->id);
        } else {
            $query->where('user_id', $this->user()->getKey());
        }

        return $query->first(['id', 'monthly_price', 'deposit_is_offer', 'deposit_amount']);
    }

    protected function propertyDepositRules(bool $amountRequired, bool $allowNullableAmount = false): array
    {
        $amountRules = [$amountRequired ? 'required' : 'sometimes'];

        if ($allowNullableAmount) {
            $amountRules[] = 'nullable';
        }

        array_push($amountRules, 'numeric', 'gt:0', 'decimal:0,2', 'max:99999999');

        return [
            'deposit' => [
                'sometimes',
                'array:amount,terms',
            ],
            'deposit.amount' => $amountRules,
            'deposit.terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
