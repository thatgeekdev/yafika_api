<?php

namespace App\Http\Requests\Auth;

use App\Enums\OtpPurpose;
use App\Rules\MozambicanPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RequestOtpRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => [
                'required', 'string', new MozambicanPhone,
                // Registering a number that already has an account fails here,
                // before any SMS is spent.
                Rule::when(
                    $this->input('purpose') === OtpPurpose::Register->value,
                    [Rule::unique('users', 'phone')],
                ),
            ],
            'purpose' => ['required', Rule::enum(OtpPurpose::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.unique' => 'Já existe uma conta com este número. Inicie sessão ou recupere a palavra-passe.',
        ];
    }

    public function phone(): string
    {
        return (string) $this->validated('phone');
    }

    public function purpose(): OtpPurpose
    {
        return OtpPurpose::from((string) $this->validated('purpose'));
    }
}
