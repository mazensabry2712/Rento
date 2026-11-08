<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFavoriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Only approved, non-archived properties can be newly favorited.
     *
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
                        ->where('is_approved', true)
                        ->where('status', 'approved')
                        ->whereNull('deleted_at')
                        ->when(
                            $this->user()?->role === UserRole::Tenant,
                            fn (Builder $query) => $query->where('property_type', 'tenant'),
                        ),
                ),
            ],
        ];
    }
}
