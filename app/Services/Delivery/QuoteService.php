<?php

namespace App\Services\Delivery;

use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\DeliveryQuote;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Stores\StoreAvailability;

/**
 * Cria cotações. O servidor é a autoridade: preços, opções e tarifa vêm da
 * base de dados; da app só se aceitam identificadores e quantidades.
 */
class QuoteService
{
    public function __construct(
        private readonly StoreAvailability $availability,
        private readonly ServiceAreaChecker $area,
        private readonly PricingRuleService $rules,
        private readonly PricingService $pricing,
    ) {}

    /**
     * @param  list<array{product_id: int, quantity: int, option_ids?: list<int>}>  $lines
     */
    public function create(User $user, Store $store, Address $address, array $lines): DeliveryQuote
    {
        $this->assertStoreAcceptsOrders($store);

        $latitude = (float) $address->latitude;
        $longitude = (float) $address->longitude;

        $this->assertDeliverable($store, $latitude, $longitude);

        $items = $this->buildItems($store, $lines);

        $rule = $this->rules->activeAt();

        if ($rule === null) {
            throw new ApiException(
                'pricing_unavailable',
                'O cálculo da entrega não está disponível neste momento. Tente mais tarde.',
                503,
            );
        }

        // A loja tem de ter localização para medir a distância (garantido por assertDeliverable no raio;
        // aqui cobre também lojas sem raio mas sem coordenadas).
        if ($store->latitude === null || $store->longitude === null) {
            throw new ApiException('store_without_location', 'Esta loja não está disponível para entrega neste momento.', 409);
        }

        $price = $this->pricing->quote($rule, (float) $store->latitude, (float) $store->longitude, $latitude, $longitude);

        $subtotal = array_sum(array_column($items, 'line_total_minor'));

        return DeliveryQuote::query()->create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'address_id' => $address->id,
            'delivery_pricing_rule_id' => $rule->id,
            'currency' => $rule->currency,
            'destination_latitude' => $address->latitude,
            'destination_longitude' => $address->longitude,
            'destination_neighborhood' => $address->neighborhood,
            'destination_reference_point' => $address->reference_point,
            'destination_instructions' => $address->instructions,
            'distance_m' => $price->straightLineMetres,
            'items' => $items,
            'delivery_breakdown' => $price->toArray(),
            'items_subtotal_minor' => $subtotal,
            'delivery_fee_minor' => $price->feeMinor,
            'total_minor' => $subtotal + $price->feeMinor,
            'expires_at' => now()->addMinutes((int) config('delivery.quote_ttl_minutes')),
        ])->refresh();
    }

    private function assertStoreAcceptsOrders(Store $store): void
    {
        if ($store->is_paused) {
            throw new ApiException('store_paused', 'Esta loja pausou os pedidos por agora.', 409);
        }

        if (! $this->availability->isOpenAt($store)) {
            throw new ApiException('store_closed', 'Esta loja está fechada neste momento.', 409);
        }
    }

    private function assertDeliverable(Store $store, float $latitude, float $longitude): void
    {
        match ($this->area->check($store, $latitude, $longitude)) {
            ServiceAreaChecker::OUTSIDE_ZONE => throw new ApiException(
                'outside_zone',
                'Ainda não entregamos nesta morada.',
                409,
            ),
            ServiceAreaChecker::OUTSIDE_RADIUS => throw new ApiException(
                'outside_radius',
                'Esta loja não entrega tão longe.',
                409,
            ),
            ServiceAreaChecker::STORE_WITHOUT_LOCATION => throw new ApiException(
                'store_without_location',
                'Esta loja não está disponível para entrega neste momento.',
                409,
            ),
            default => null,
        };
    }

    /**
     * @param  list<array{product_id: int, quantity: int, option_ids?: list<int>}>  $lines
     * @return list<array<string, mixed>>
     */
    private function buildItems(Store $store, array $lines): array
    {
        $products = Product::query()
            ->where('store_id', $store->id)
            ->whereIn('id', array_column($lines, 'product_id'))
            ->with('optionGroups.options')
            ->get()
            ->keyBy('id');

        $items = [];

        foreach ($lines as $index => $line) {
            /** @var Product|null $product */
            $product = $products->get($line['product_id']);

            if ($product === null) {
                throw new ApiException(
                    'invalid_item',
                    'Um dos produtos não pertence a esta loja ou já não existe.',
                    422,
                    ['line' => $index, 'product_id' => $line['product_id']],
                );
            }

            if (! $product->is_available) {
                throw new ApiException(
                    'product_unavailable',
                    "«{$product->name}» está esgotado.",
                    409,
                    ['line' => $index, 'product_id' => $product->id],
                );
            }

            [$options, $delta] = $this->resolveOptions($product, $line['option_ids'] ?? [], $index);

            $unit = $product->price_minor + $delta;

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => $line['quantity'],
                'base_price_minor' => $product->price_minor,
                'options' => $options,
                'unit_price_minor' => $unit,
                'line_total_minor' => $unit * $line['quantity'],
            ];
        }

        return $items;
    }

    /**
     * @param  list<int>  $optionIds
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function resolveOptions(Product $product, array $optionIds, int $line): array
    {
        /** @var array<int, array{0: OptionGroup, 1: Option}> $byId */
        $byId = [];
        foreach ($product->optionGroups as $group) {
            foreach ($group->options as $option) {
                $byId[$option->id] = [$group, $option];
            }
        }

        $chosen = [];
        $perGroup = [];
        $delta = 0;

        foreach ($optionIds as $optionId) {
            if (! isset($byId[$optionId])) {
                throw new ApiException(
                    'invalid_option',
                    'Uma das opções escolhidas não pertence a este produto.',
                    422,
                    ['line' => $line, 'option_id' => $optionId],
                );
            }

            [$group, $option] = $byId[$optionId];

            if (! $option->is_available) {
                throw new ApiException(
                    'option_unavailable',
                    "A opção «{$option->name}» está esgotada.",
                    409,
                    ['line' => $line, 'option_id' => $option->id],
                );
            }

            $perGroup[$group->id] = ($perGroup[$group->id] ?? 0) + 1;
            $delta += $option->price_delta_minor;
            $chosen[] = [
                'option_id' => $option->id,
                'group' => $group->name,
                'name' => $option->name,
                'price_delta_minor' => $option->price_delta_minor,
            ];
        }

        foreach ($product->optionGroups as $group) {
            $count = $perGroup[$group->id] ?? 0;

            if ($count < $group->min_select || $count > $group->max_select) {
                throw new ApiException(
                    'invalid_option_selection',
                    $group->min_select === $group->max_select || $count < $group->min_select
                        ? "Escolha pelo menos {$group->min_select} em «{$group->name}»."
                        : "Escolha no máximo {$group->max_select} em «{$group->name}».",
                    422,
                    ['line' => $line, 'option_group_id' => $group->id, 'min' => $group->min_select, 'max' => $group->max_select],
                );
            }
        }

        return [$chosen, $delta];
    }
}
