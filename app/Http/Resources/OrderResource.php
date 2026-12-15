<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que o cliente vê do seu pedido: três estados, valores, itens e linha do tempo.
 * A comissão e o valor do entregador são internos e não saem.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'payment_method' => $this->payment_method->value,
            'store' => $this->whenLoaded('store', fn () => [
                'id' => $this->store->id,
                'name' => $this->store->name,
            ]),
            'currency' => $this->currency,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'options' => $item->options,
                'unit_price_minor' => $item->unit_price_minor,
                'line_total_minor' => $item->line_total_minor,
            ])->all()),
            // A tentativa de pagamento mais recente (para o ecrã "confirme no seu telemóvel").
            'payment' => $this->whenLoaded('latestPayment', fn () => $this->latestPayment === null ? null : (new PaymentResource($this->latestPayment))->resolve()),
            'items_subtotal_minor' => $this->items_subtotal_minor,
            'delivery_fee_minor' => $this->delivery_fee_minor,
            'total_minor' => $this->total_minor,
            'destination' => [
                'latitude' => (float) $this->destination_latitude,
                'longitude' => (float) $this->destination_longitude,
                'neighborhood' => $this->destination_neighborhood,
                'reference_point' => $this->destination_reference_point,
                'instructions' => $this->destination_instructions,
            ],
            'notes' => $this->customer_notes,
            'estimated_prep_minutes' => $this->estimated_prep_minutes,
            'placed_at' => $this->placed_at->toIso8601String(),
            'timeline' => $this->whenLoaded('history', fn () => $this->history->map(fn (OrderStatusHistory $entry) => [
                'status' => $entry->to_status->value,
                'at' => $entry->created_at->toIso8601String(),
                // O motivo é do cliente ou da loja; a identidade de quem agiu não sai.
                'by' => $entry->actor_type,
                'reason' => $entry->reason,
            ])->all()),
        ];
    }
}
