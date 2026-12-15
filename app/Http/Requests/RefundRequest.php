<?php

namespace App\Http\Requests;

use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;

class RefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.refund') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Omitido = reembolso do que ainda resta.
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }

    public function idempotencyKey(): string
    {
        $key = $this->header('Idempotency-Key');

        if (! is_string($key) || preg_match('/^[A-Za-z0-9_\-:.]{8,80}$/', $key) !== 1) {
            throw new ApiException('idempotency_key_required', 'Falta o cabeçalho Idempotency-Key (8 a 80 caracteres: letras, números, - _ . :).', 400);
        }

        return $key;
    }
}
