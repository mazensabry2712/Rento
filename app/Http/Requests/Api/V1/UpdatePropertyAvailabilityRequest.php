<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyAvailabilityRequest extends FormRequest
{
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
            'availability_status' => ['required', Rule::in(['available', 'rented'])],
        ];
    }
}
