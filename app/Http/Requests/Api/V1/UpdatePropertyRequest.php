<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Owner;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:5', 'max:255'],
            'monthly_price' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999999'],
            'rooms_count' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'bathrooms_count' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'property_type' => ['sometimes', 'required', Rule::in(['student', 'tenant'])],
            'district' => ['sometimes', 'required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'capacity' => [
                'sometimes',
                'required_if:property_type,student',
                'prohibited_unless:property_type,student',
                'integer',
                'min:1',
                'max:100',
            ],
            'housing_type' => [
                'sometimes',
                'required_if:property_type,student',
                'prohibited_unless:property_type,student',
                Rule::in(['boys', 'girls']),
            ],
            'amenities' => ['sometimes', 'array', 'max:50'],
            'amenities.*' => ['integer', 'distinct', 'exists:amenities,id'],
        ];
    }
}
