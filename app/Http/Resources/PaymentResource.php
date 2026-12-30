<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que o cliente vê de uma tentativa de pagamento. Nunca a referência
 * interna do fornecedor nem o número completo do telemóvel.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'method' => $this->method->value,
            'status' => $this->status->value,
            'amount_minor' => $this->amount_minor,
            'currency' => $this->currency,
            'payer_hint' => $this->payer_hint,
            'failure_code' => $this->failure_code,
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
