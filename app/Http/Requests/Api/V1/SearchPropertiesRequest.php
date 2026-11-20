<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Property;
use App\Support\EgyptLocationLabels;
use App\Support\LookupCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchPropertiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $governorate = $this->input('governorate');
        $city = $this->input('city');
        $normalized = [];

        if (is_string($governorate)) {
            $governorate = trim($governorate);
            $normalized['governorate'] = EgyptLocationLabels::governorateValue($governorate);
        }

        if (is_string($city)) {
            $normalized['city'] = EgyptLocationLabels::cityValue(
                is_string($governorate) ? $governorate : null,
                trim($city),
            );
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $governorates = app(LookupCatalog::class)->governorateValues();
        $cities = array_column(config('egypt_cities.'.$this->input('governorate'), []), 'value');

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:255'],
            'governorate' => ['sometimes', 'nullable', 'string', Rule::in($governorates)],
            'city' => ['sometimes', 'nullable', 'string', 'max:255', Rule::in($cities)],
            'min_rooms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'min_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'max_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999', ...$this->atLeast('min_price')],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'min_capacity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'max_capacity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100', ...$this->capacityAtLeastRules()],
            'property_type' => ['sometimes', 'nullable', Rule::in(['student', 'tenant'])],
            'housing_type' => ['sometimes', 'nullable', Rule::in(['boys', 'girls'])],
            'air_conditioning' => ['sometimes', 'nullable', Rule::in(['normal', 'air_conditioned'])],
            'include_rented' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'nullable', Rule::in(array_keys(Property::SEARCH_SORTS))],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * Require max_capacity to be no smaller than either supplied lower-bound alias.
     *
     * @return list<string>
     */
    private function capacityAtLeastRules(): array
    {
        $rules = [];

        foreach (['min_capacity', 'capacity'] as $field) {
            if ($this->filled($field)) {
                $rules[] = 'gte:'.$field;
            }
        }

        return $rules;
    }

    /**
     * Require an upper bound to be at least its lower bound, but only when the lower bound was sent.
     *
     * @return list<string>
     */
    private function atLeast(string $lowerBoundField): array
    {
        return $this->filled($lowerBoundField) ? ['gte:'.$lowerBoundField] : [];
    }
}
