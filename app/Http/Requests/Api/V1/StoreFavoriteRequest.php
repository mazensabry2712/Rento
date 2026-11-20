<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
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
                        ->where('is_hidden', false)
                        ->whereNull('deleted_at')
                        ->when(
                            $this->user()?->role?->canManageProperties(),
                            fn (Builder $query) => $query->where('user_id', '!=', $this->user()->id),
                        )
                        ->where(function (Builder $query): void {
                            $query->whereNull('company_id')
                                ->orWhereIn('company_id', Company::query()
                                    ->select('id')
                                    ->where('status', 'active'));
                        })
                        ->when(
                            $this->user()?->role === UserRole::Tenant,
                            fn (Builder $query) => $query->where('property_type', 'tenant'),
                        )
                        ->when(
                            $this->user()?->role === UserRole::Student,
                            function (Builder $query): void {
                                $housingType = match ($this->user()->gender) {
                                    'male' => 'boys',
                                    'female' => 'girls',
                                    default => null,
                                };

                                $query->where(fn (Builder $audience) => $audience
                                    ->where('property_type', '!=', 'student')
                                    ->orWhere('housing_type', $housingType));
                            },
                        ),
                ),
            ],
        ];
    }
}
