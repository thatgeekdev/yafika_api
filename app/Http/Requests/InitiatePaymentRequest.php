<?php

namespace App\Http\Requests;

use App\Exceptions\ApiException;
use App\Http\Requests\Auth\NormalizesPhone;
use App\Rules\MozambicanPhone;
use Illuminate\Foundation\Http\FormRequest;

class InitiatePaymentRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Telemóvel que vai confirmar o pagamento; por omissão, o da conta.
            'phone' => ['sometimes', 'nullable', 'string', new MozambicanPhone],
        ];
    }

    public function idempotencyKey(): string
    {
        $key = $this->header('Idempotency-Key');

        if (! is_string($key) || preg_match('/^[A-Za-z0-9_\-:.]{8,80}$/', $key) !== 1) {
            throw new ApiException(
                'idempotency_key_required',
                'Falta o cabeçalho Idempotency-Key (8 a 80 caracteres: letras, números, - _ . :).',
                400,
            );
        }

        return $key;
    }
}
