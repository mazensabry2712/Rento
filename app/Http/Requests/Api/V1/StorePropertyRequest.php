<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesPropertyDeposit;
use App\Support\LookupCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePropertyRequest extends FormRequest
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
        return [
            'title' => ['required', 'string', 'min:5', 'max:255'],
            'monthly_price' => ['required_unless:property_type,student', 'nullable', 'numeric', 'gt:0', 'max:99999999'],
            'has_elevator' => ['sometimes', 'nullable', 'boolean'],
            'floor_number' => ['required', 'integer', 'between:-2,200'],
            'rooms_count' => ['required', 'integer', 'min:0', 'max:100'],
            'bathrooms_count' => ['required', 'integer', 'min:0', 'max:100'],
            'property_type' => ['required', Rule::in(['student', 'tenant'])],
            'air_conditioning' => [
                'required_if:property_type,tenant',
                'prohibited_unless:property_type,tenant',
                Rule::in(['normal', 'air_conditioned']),
            ],
            'governorate' => [
                'required',
                'string',
                Rule::in(app(LookupCatalog::class)->governorateValues()),
            ],
            'city' => [
                'required',
                'string',
                Rule::in(array_column(config('egypt_cities.'.$this->input('governorate'), []), 'value')),
            ],
            'district' => ['required', 'string', 'max:255'],
            'address_description' => ['required', 'string', 'min:5', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'capacity' => [
                'required_if:property_type,student',
                'prohibited_unless:property_type,student',
                'integer',
                'min:1',
                'max:100',
            ],
            'housing_type' => [
                'required_if:property_type,student',
                'prohibited_unless:property_type,student',
                Rule::in(['boys', 'girls']),
            ],
            'amenities' => ['sometimes', 'array', 'max:50'],
            'amenities.*' => ['integer', 'distinct', 'exists:amenities,id'],
        ] + $this->propertyDepositRules(
            amountRequired: false,
            allowNullableAmount: $this->input('property_type') === 'student',
        );
    }
}
