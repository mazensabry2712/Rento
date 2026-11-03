<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine whether the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'gender' => ['sometimes', 'required', Rule::in(['male', 'female'])],
            'phone' => ['sometimes', 'required', 'string', 'max:32'],
            'governorate' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::prohibitedIf(fn (): bool => $this->user()->role === UserRole::Owner),
            ],
        ];
    }
}
