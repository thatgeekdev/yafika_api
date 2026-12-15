<?php

namespace App\Http\Requests\Courier;

use Illuminate\Foundation\Http\FormRequest;

class CompleteDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^\d{4}$/']];
    }

    /**
     * O código não volta nas mensagens de validação.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.regex' => 'O código tem 4 dígitos.'];
    }
}
