<?php

namespace App\Services\Orders;

use App\Enums\NotificationType;
use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\DeliveryQuote;
use App\Models\Option;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Delivery\ServiceAreaChecker;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Notifications\NotificationService;
use App\Services\Stores\StoreAvailability;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cria o pedido a partir de uma cotação válida.
 *
 * - Idempotente: a mesma chave do mesmo cliente com o mesmo pedido devolve o
 *   pedido já criado; com um pedido diferente é recusada.
 * - Uma cotação gera um só pedido: a linha da cotação é bloqueada, por isso
 *   dois pedidos em paralelo com a mesma cotação não passam os dois.
 * - Preços e totais são os da cotação (que o servidor calculou); nunca os da app.
 * - Revalida o que pode ter mudado desde a cotação: loja, zona e disponibilidade.
 */
class OrderPlacementService
{
    public function __construct(
        private readonly StoreAvailability $availability,
        private readonly ServiceAreaChecker $area,
        private readonly NotificationService $notifications,
        private readonly DirectPaymentService $direct,
    ) {}

    public function place(User $user, string $idempotencyKey, string $quoteId, PaymentMethod $method, ?string $notes): PlacedOrder
    {
        $notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $hash = $this->hash($quoteId, $method, $notes);

        $existing = $this->existing($user, $idempotencyKey);
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        try {
            return DB::transaction(fn (): PlacedOrder => $this->createOrder($user, $idempotencyKey, $quoteId, $method, $notes, $hash));
        } catch (UniqueConstraintViolationException) {
            // Corrida entre dois pedidos com a mesma chave: o outro ganhou; devolve o dele.
            $winner = $this->existing($user, $idempotencyKey);

            if ($winner === null) {
                throw new ApiException('quote_already_used', 'Esta cotação já foi usada num pedido.', 409);
            }

            return $this->replay($winner, $hash);
        }
    }

    private function createOrder(User $user, string $key, string $quoteId, PaymentMethod $method, ?string $notes, string $hash): PlacedOrder
    {
        // Bloqueia a cotação: só um pedido de cada vez passa por aqui para a mesma cotação.
        /** @var DeliveryQuote $quote */
        $quote = DeliveryQuote::query()->where('user_id', $user->id)->whereKey($quoteId)->lockForUpdate()->firstOrFail();

        // Pode ter sido criado por um pedido concorrente enquanto esperávamos pelo bloqueio.
        $existing = $this->existing($user, $key);
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        if (Order::query()->where('delivery_quote_id', $quote->id)->exists()) {
            throw new ApiException('quote_already_used', 'Esta cotação já foi usada num pedido.', 409);
        }

        if ($quote->isExpiredAt()) {
            throw new ApiException('quote_expired', 'O preço expirou. Confirme o pedido de novo para ver o preço actual.', 410);
        }

        $store = Store::query()->visible()->with('partner')->find($quote->store_id);

        if ($store === null) {
            throw new ApiException('store_unavailable', 'Esta loja já não está disponível.', 409);
        }

        $this->revalidate($store, $quote);

        if ($method === PaymentMethod::Direct) {
            $this->direct->assertStoreCanReceive($store);
        }

        $commission = $this->commission($store, $quote->items_subtotal_minor);
        $now = now();

        // Numerário segue logo para a loja (paga-se na entrega); pagamento electrónico espera a confirmação.
        $initial = in_array($method, [PaymentMethod::Cash, PaymentMethod::Direct], true) ? OrderStatus::PendingPartner : OrderStatus::AwaitingPayment;

        $order = new Order;
        $order->forceFill([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'delivery_quote_id' => $quote->id,
            'delivery_pricing_rule_id' => $quote->delivery_pricing_rule_id,
            'status' => $initial,
            'payment_status' => PaymentStatus::Pending,
            'payment_method' => $method,
            'currency' => $quote->currency,
            'items_subtotal_minor' => $quote->items_subtotal_minor,
            'delivery_fee_minor' => $quote->delivery_fee_minor,
            'total_minor' => $quote->total_minor,
            'commission_bps' => $commission['bps'],
            'commission_minor' => $commission['minor'],
            'store_amount_minor' => $commission['store'],
            'courier_amount_minor' => (int) ($quote->delivery_breakdown['courier_earning_minor'] ?? 0),
            'destination_latitude' => $quote->destination_latitude,
            'destination_longitude' => $quote->destination_longitude,
            'destination_neighborhood' => $quote->destination_neighborhood,
            'destination_reference_point' => $quote->destination_reference_point,
            'destination_instructions' => $quote->destination_instructions,
            'distance_m' => $quote->distance_m,
            'customer_notes' => $notes,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'placed_at' => $now,
        ])->save();

        foreach ($quote->items as $line) {
            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $line['product_id'],
                'name' => $line['name'],
                'quantity' => $line['quantity'],
                'base_price_minor' => $line['base_price_minor'],
                'options' => $line['options'],
                'unit_price_minor' => $line['unit_price_minor'],
                'line_total_minor' => $line['line_total_minor'],
            ]);
        }

        if ($method === PaymentMethod::Cash) {
            Payment::query()->create([
                'order_id' => $order->id,
                'method' => PaymentMethod::Cash,
                'provider' => 'cash',
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'status' => PaymentAttemptStatus::Pending,
            ]);
        }

        if ($method === PaymentMethod::Direct) {
            $this->direct->createParts($order);
        }

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => $initial,
            'actor_type' => OrderActor::Customer->value,
            'actor_id' => $user->id,
            'reason' => null,
            'created_at' => $now,
        ]);

        // Numerário chega logo à loja; o electrónico só depois de pago.
        if ($initial === OrderStatus::PendingPartner) {
            $this->notifications->notifyStore($store->id, NotificationType::StoreNewOrder, ['number' => $order->number], ['order_id' => $order->id]);
        }

        return new PlacedOrder($order->refresh(), false);
    }

    /**
     * Loja aberta, zona e disponibilidade podem ter mudado nos últimos minutos.
     */
    private function revalidate(Store $store, DeliveryQuote $quote): void
    {
        if ($store->is_paused) {
            throw new ApiException('store_paused', 'Esta loja pausou os pedidos por agora.', 409);
        }

        if (! $this->availability->isOpenAt($store)) {
            throw new ApiException('store_closed', 'Esta loja está fechada neste momento.', 409);
        }

        if (! $this->area->covers($store, (float) $quote->destination_latitude, (float) $quote->destination_longitude)) {
            throw new ApiException('outside_zone', 'Já não entregamos nesta morada.', 409);
        }

        $productIds = array_values(array_unique(array_column($quote->items, 'product_id')));

        $available = Product::query()
            ->where('store_id', $store->id)
            ->where('is_available', true)
            ->whereIn('id', $productIds)
            ->pluck('id')
            ->all();

        foreach ($quote->items as $line) {
            if (! in_array($line['product_id'], $available, true)) {
                throw new ApiException(
                    'product_unavailable',
                    "«{$line['name']}» já não está disponível.",
                    409,
                    ['product_id' => $line['product_id']],
                );
            }
        }

        $optionIds = [];
        foreach ($quote->items as $line) {
            foreach ($line['options'] as $option) {
                $optionIds[] = $option['option_id'];
            }
        }

        if ($optionIds !== []) {
            $optionIds = array_values(array_unique($optionIds));
            $okIds = Option::query()->whereIn('id', $optionIds)->where('is_available', true)->pluck('id')->all();

            foreach (array_diff($optionIds, $okIds) as $missing) {
                throw new ApiException('option_unavailable', 'Uma das opções escolhidas já não está disponível.', 409, ['option_id' => $missing]);
            }
        }
    }

    /**
     * Comissão copiada do parceiro no momento do pedido, sobre o subtotal dos itens
     * (meio arredonda para cima). Sem percentagem definida fica tudo nulo: a decisão
     * comercial é do dono do projecto e nunca se inventa um valor.
     *
     * @return array{bps: int|null, minor: int|null, store: int|null}
     */
    private function commission(Store $store, int $subtotal): array
    {
        $bps = $store->partner->commission_bps;

        if ($bps === null) {
            return ['bps' => null, 'minor' => null, 'store' => null];
        }

        $commission = intdiv($subtotal * $bps + 5000, 10000);

        return ['bps' => $bps, 'minor' => $commission, 'store' => $subtotal - $commission];
    }

    private function existing(User $user, string $key): ?Order
    {
        return Order::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
    }

    private function replay(Order $order, string $hash): PlacedOrder
    {
        if (! hash_equals($order->request_hash, $hash)) {
            throw new ApiException(
                'idempotency_key_reused',
                'Esta chave já foi usada para um pedido diferente.',
                422,
            );
        }

        return new PlacedOrder($order, true);
    }

    private function hash(string $quoteId, PaymentMethod $method, ?string $notes): string
    {
        return hash('sha256', json_encode([$quoteId, $method->value, $notes], JSON_THROW_ON_ERROR));
    }
}
