<?php

namespace App\Http\Requests\Auth;

use App\Rules\MozambicanPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', new MozambicanPhone],
            'otp_code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'password' => ['required', 'string', 'max:72', Password::min(8)->letters()->numbers()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'otp_code.regex' => 'O código deve ter apenas algarismos.',
        ];
    }
}
