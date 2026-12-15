<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;

/**
 * Rewrites the "phone" input to E.164 before validation, so that uniqueness
 * checks and lookups always compare the same format. Invalid numbers are left
 * untouched and rejected by the MozambicanPhone rule.
 *
 * @mixin \Illuminate\Foundation\Http\FormRequest
 */
trait NormalizesPhone
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && ($normalized = PhoneNumber::normalize($phone)) !== null) {
            $this->merge(['phone' => $normalized]);
        }
    }
}
