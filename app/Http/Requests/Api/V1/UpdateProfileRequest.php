<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\EgyptianMobilePhone;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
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
            'full_name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', new EgyptianMobilePhone()],
            'guardian_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'secondary_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'university' => ['sometimes', 'required', 'string', 'max:255', Rule::prohibitedIf(fn () => $this->user()?->role?->value !== 'student')],
            'college' => ['sometimes', 'required', 'string', 'max:255', Rule::prohibitedIf(fn () => $this->user()?->role?->value !== 'student')],
            'academic_year' => ['sometimes', 'required', 'string', 'in:1,2,3,4,5,6,graduate', Rule::prohibitedIf(fn () => $this->user()?->role?->value !== 'student')],
            'governorate' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
