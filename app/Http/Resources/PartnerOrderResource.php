<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que a loja vê do pedido: o que preparar, quando e quanto lhe cabe.
 * Do cliente só o primeiro nome (para chamar quem recolhe); nunca o telefone
 * nem a morada, que são do entregador e da entrega.
 *
 * @mixin Order
 */
class PartnerOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'store_id' => $this->store_id,
            'status' => $this->status->value,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'customer_first_name' => $this->whenLoaded('customer', fn () => $this->firstName($this->customer->name)),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'name' => $item->name,
                'quantity' => $item->quantity,
                'options' => array_map(fn (array $o) => ['group' => $o['group'] ?? null, 'name' => $o['name']], $item->options),
                'unit_price_minor' => $item->unit_price_minor,
                'line_total_minor' => $item->line_total_minor,
            ])->all()),
            'notes' => $this->customer_notes,
            'currency' => $this->currency,
            'items_subtotal_minor' => $this->items_subtotal_minor,
            'commission_minor' => $this->commission_minor,
            'store_amount_minor' => $this->store_amount_minor,
            'estimated_prep_minutes' => $this->estimated_prep_minutes,
            'placed_at' => $this->placed_at->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'timeline' => $this->whenLoaded('history', fn () => $this->history->map(fn (OrderStatusHistory $entry) => [
                'status' => $entry->to_status->value,
                'at' => $entry->created_at->toIso8601String(),
                'by' => $entry->actor_type,
                'by_user_id' => $entry->actor_id,
                'reason' => $entry->reason,
            ])->all()),
        ];
    }

    private function firstName(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        return explode(' ', trim($name))[0];
    }
}
