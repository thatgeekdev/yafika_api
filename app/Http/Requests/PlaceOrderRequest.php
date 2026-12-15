<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quote_id' => ['required', 'string', 'size:26'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * A chave tem de vir no cabeçalho: sem ela, repetir o pedido (rede lenta, duplo toque)
     * criaria um pedido a mais.
     */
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
