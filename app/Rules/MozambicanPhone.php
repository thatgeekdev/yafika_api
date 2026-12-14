<?php

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts any common way of writing a Mozambican mobile number. Form requests
 * normalise the value to E.164 before validation runs (see prepareForValidation).
 */
class MozambicanPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PhoneNumber::isValid($value)) {
            $fail('Indique um número de telemóvel moçambicano válido (ex.: 84 123 4567).');
        }
    }
}
