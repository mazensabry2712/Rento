<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesPropertyDeposit;
use App\Models\Company;
use App\Models\Property;
use App\Support\LookupCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyRequest extends FormRequest
{
    use ValidatesPropertyDeposit;

    public function authorize(): bool
    {
        return $this->user()?->role?->canManageProperties() ?? false;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $effectivePropertyType = $this->effectivePropertyType();

        return [
            'title' => ['sometimes', 'required', 'string', 'min:5', 'max:255'],
            'monthly_price' => ['sometimes', Rule::requiredIf($effectivePropertyType !== 'student'), 'nullable', 'numeric', 'gt:0', 'max:99999999'],
            'has_elevator' => ['sometimes', 'nullable', 'boolean'],
            'floor_number' => ['sometimes', 'nullable', 'integer', 'between:-2,200'],
            'rooms_count' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'bathrooms_count' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'property_type' => ['sometimes', 'required', Rule::in(['student', 'tenant'])],
            'air_conditioning' => [
                'sometimes',
                Rule::prohibitedIf($effectivePropertyType !== 'tenant'),
                Rule::requiredIf($this->input('property_type') === 'tenant'),
                Rule::in(['normal', 'air_conditioned']),
            ],
            'governorate' => [
                'sometimes',
                'required',
                'string',
                Rule::in(app(LookupCatalog::class)->governorateValues()),
            ],
            'city' => [
                'sometimes',
                'required_with:governorate',
                'string',
                Rule::in(array_column(config('egypt_cities.'.$this->effectiveGovernorate(), []), 'value')),
            ],
            'district' => ['sometimes', 'required', 'string', 'max:255'],
            'address_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'capacity' => [
                Rule::prohibitedIf($effectivePropertyType !== 'student'),
                Rule::requiredIf($this->input('property_type') === 'student'),
                'integer',
                'min:1',
                'max:100',
            ],
            'housing_type' => [
                Rule::prohibitedIf($effectivePropertyType !== 'student'),
                Rule::requiredIf($this->input('property_type') === 'student'),
                Rule::in(['boys', 'girls']),
            ],
            'amenities' => ['sometimes', 'array', 'max:50'],
            'amenities.*' => ['integer', 'distinct', 'exists:amenities,id'],
        ] + $this->propertyDepositRules(
            amountRequired: false,
            allowNullableAmount: $effectivePropertyType === 'student',
        );
    }

    private function effectiveGovernorate(): ?string
    {
        $requestedGovernorate = $this->input('governorate');

        if (is_string($requestedGovernorate)) {
            return $requestedGovernorate;
        }

        $propertyId = $this->route('property');

        if (! is_numeric($propertyId) || $this->user() === null) {
            return null;
        }

        return $this->validationProperty()?->governorate;
    }

    private function effectivePropertyType(): ?string
    {
        $requestedType = $this->input('property_type');

        if (is_string($requestedType)) {
            return $requestedType;
        }

        $propertyId = $this->route('property');

        if (! is_numeric($propertyId) || $this->user() === null) {
            return null;
        }

        return $this->validationProperty()?->property_type;
    }

    private function validationProperty(): ?Property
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

        return $query->first();
    }
}
