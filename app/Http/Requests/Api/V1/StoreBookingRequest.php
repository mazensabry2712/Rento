<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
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
                        ->where('is_hidden', false)
                        ->whereNull('deleted_at')
                        ->when(
                            $this->user()?->role === UserRole::Tenant,
                            fn (Builder $query) => $query->where('property_type', 'tenant'),
                        ),
                ),
            ],
            'room_id' => ['sometimes', 'nullable', 'integer', 'exists:property_rooms,id'],
            'beds_count' => ['sometimes', 'integer', 'between:1,50'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
