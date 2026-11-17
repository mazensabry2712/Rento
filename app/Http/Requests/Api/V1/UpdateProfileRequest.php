<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\EgyptianMobilePhone;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->user()?->role?->value !== 'student' && $this->exists('smoking_status')) {
                $validator->errors()->add('smoking_status', 'The smoking status field is only available to students.');
            }

            if ($this->user()?->role?->value !== 'student'
                || (! $this->exists('university') && ! $this->exists('college'))) {
                return;
            }

            $profile = $this->user()->studentProfile;
            $university = $this->input('university', $profile?->university);
            $collegeValue = $this->input('college', $profile?->college);

            if (! is_string($university) || ! is_string($collegeValue)) {
                return;
            }

            $matchesUniversity = collect(config('rento.lookups.colleges', []))->contains(
                fn (array $college): bool => ($college['value'] ?? null) === $collegeValue
                    && ($college['university'] ?? null) === $university,
            );

            if (! $matchesUniversity) {
                $validator->errors()->add('college', 'The selected college does not belong to the selected university.');
            }
        });
    }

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
            'smoking_status' => ['sometimes', 'nullable', 'string', Rule::in(['smoker', 'non_smoker']), Rule::prohibitedIf(fn () => $this->user()?->role?->value !== 'student')],
            'governorate' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
