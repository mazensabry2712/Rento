<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class EgyptianMobilePhone implements ValidationRule
{
    /**
     * Accept Egyptian mobile numbers in local or international form:
     * 01012345678, +201012345678, or 00201012345678.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)
            || preg_match('/\A(?:\+20|0020|0)?1[0125][0-9]{8}\z/', $value) !== 1) {
            $fail('The :attribute must be a valid Egyptian mobile number.');
        }
    }
}
