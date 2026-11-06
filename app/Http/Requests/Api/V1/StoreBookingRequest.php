<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'property_id' => [
                'required',
                'integer',
                Rule::exists('properties', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('status', 'approved')
                        ->where('is_approved', true)
                        ->where('availability_status', 'available')
                        ->whereNull('deleted_at'),
                ),
            ],
            'duration_months' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
