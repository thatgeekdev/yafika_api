<?php

namespace App\Http\Resources;

use App\Models\DeliveryQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O cliente vê o que paga. A divisão entregador/plataforma é interna e não sai.
 *
 * @mixin DeliveryQuote
 */
class QuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $breakdown = $this->delivery_breakdown;

        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'address_id' => $this->address_id,
            'currency' => $this->currency,
            'items' => $this->items,
            'items_subtotal_minor' => $this->items_subtotal_minor,
            'delivery' => [
                'distance_m' => $this->distance_m,
                'lines' => $breakdown['lines'] ?? [],
                'adjustment' => $breakdown['adjustment'] ?? null,
                'fee_minor' => $this->delivery_fee_minor,
            ],
            'total_minor' => $this->total_minor,
            'expires_at' => $this->expires_at->toIso8601String(),
            'is_expired' => $this->isExpiredAt(),
        ];
    }
}
