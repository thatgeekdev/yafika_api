<?php

namespace App\Http\Requests\Auth;

use App\Rules\MozambicanPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', new MozambicanPhone, Rule::unique('users', 'phone')],
            'password' => ['required', 'string', 'max:72', Password::min(8)->letters()->numbers()],
            'otp_code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.unique' => 'Já existe uma conta com este número. Inicie sessão ou recupere a palavra-passe.',
            'otp_code.regex' => 'O código deve ter apenas algarismos.',
        ];
    }
}
