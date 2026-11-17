<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadPropertyPhotosRequest extends FormRequest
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
            'category' => ['required', Rule::in(['main', 'bedroom', 'bathroom', 'kitchen', 'elevator', 'other'])],
            'room_id' => ['sometimes', 'nullable', 'integer', 'exists:property_rooms,id'],
            'space_label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'photos' => ['required', 'array', 'min:1', 'max:30'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
