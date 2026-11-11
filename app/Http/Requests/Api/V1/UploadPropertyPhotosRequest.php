<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadPropertyPhotosRequest extends FormRequest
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
            'category' => ['required', Rule::in(['main', 'bedroom', 'bathroom', 'kitchen', 'elevator', 'other'])],
            'photos' => ['required', 'array', 'min:6', 'max:30'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
