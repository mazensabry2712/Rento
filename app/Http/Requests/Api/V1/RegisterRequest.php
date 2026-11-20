<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\EgyptianMobilePhone;
use App\Support\LookupCatalog;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine whether the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>|string>
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('role') !== 'student'
                || ! $this->filled('university')
                || ! $this->filled('college')) {
                return;
            }

            $matchesUniversity = collect(app(LookupCatalog::class)->colleges())->contains(
                fn (array $college): bool => ($college['value'] ?? null) === $this->input('college')
                    && ($college['university'] ?? null) === $this->input('university'),
            );

            if (! $matchesUniversity) {
                $validator->errors()->add('college', 'The selected college does not belong to the selected university.');
            }
        });
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'role' => ['required', 'string', Rule::in(UserRole::publicRegistrationValues())],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', new EgyptianMobilePhone()],
            'guardian_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'secondary_phone' => ['sometimes', 'nullable', 'string', new EgyptianMobilePhone()],
            'national_id' => ['required', 'string', 'digits:14'],
            'religion' => ['required', 'string', Rule::in(app(LookupCatalog::class)->religionValues()), 'max:100'],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->letters()->numbers(),
            ],
            'governorate' => [
                'required_if:role,student,tenant',
                'string',
                Rule::in(app(LookupCatalog::class)->governorateValues()),
                'prohibited_if:role,owner,broker',
            ],
            'university' => ['required_if:role,student', 'string', 'max:255', 'prohibited_unless:role,student'],
            'academic_year' => ['required_if:role,student', 'string', Rule::in(['1', '2', '3', '4', '5', '6', 'graduate']), 'prohibited_unless:role,student'],
            'smoking_status' => ['sometimes', 'nullable', 'string', Rule::in(['smoker', 'non_smoker']), Rule::prohibitedIf(fn () => $this->input('role') !== 'student')],
            'college' => [
                'required_if:role,student',
                'string',
                Rule::in(app(LookupCatalog::class)->collegeValues()),
                'prohibited_unless:role,student',
            ],
            'identity_document' => ['required_if:role,student,tenant,owner,broker', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'verification_document' => [
                'required_if:role,student',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
                'prohibited_unless:role,student',
            ],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ];
    }
}
