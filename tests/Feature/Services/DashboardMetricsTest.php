<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Rating;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Period;
use Carbon\CarbonImmutable;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20 12:00:00', 'Africa/Maputo'));
    $this->metrics = app(DashboardMetrics::class);
    $this->store = Store::factory()->create(['name' => 'Maputo Food']);
    $this->other = Store::factory()->create(['name' => 'Padaria Central']);
    $this->period = Period::between('2026-12-14', '2026-12-20');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function dashOrder(Store $store, string $status, string $placedAt, array $extra = []): Order
{
    $completed = $status === OrderStatus::Completed->value;

    return Order::factory()->create(array_merge([
        'store_id' => $store->id,
        'status' => $status,
        'payment_method' => PaymentMethod::Direct->value,
        'items_subtotal_minor' => 70000, 'delivery_fee_minor' => 15782, 'total_minor' => 85782, 'courier_amount_minor' => 12626,
        'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
        'placed_at' => CarbonImmutable::parse($placedAt, 'Africa/Maputo')->utc(),
        'completed_at' => $completed ? CarbonImmutable::parse($placedAt, 'Africa/Maputo')->addHour()->utc() : null,
    ], $extra));
}

describe('Period', function () {
    it('conta os dias de Maputo e dá o período anterior com o mesmo tamanho', function () {
        $p = Period::between('2026-12-14', '2026-12-20');

        expect($p->dayCount())->toBe(7)
            ->and($p->previous()->from->format('Y-m-d'))->toBe('2026-12-07')
            ->and($p->previous()->to->format('Y-m-d'))->toBe('2026-12-13')
            ->and($p->days())->toHaveCount(7)
            // Meia-noite de Maputo é 22:00 UTC do dia anterior.
            ->and($p->start()->format('Y-m-d H:i'))->toBe('2026-12-13 22:00')
            ->and($p->end()->format('Y-m-d H:i'))->toBe('2026-12-20 22:00');
    });

    it('troca datas trocadas e limita a um ano', function () {
        expect(Period::between('2026-12-20', '2026-12-14')->from->format('Y-m-d'))->toBe('2026-12-14')
            ->and(Period::between('2020-01-01', '2026-12-20')->dayCount())->toBe(Period::MAX_DAYS);
    });

    it('as predefinições dão os intervalos certos', function () {
        expect(Period::preset('today')->dayCount())->toBe(1)
            ->and(Period::preset('7d')->from->format('Y-m-d'))->toBe('2026-12-14')
            ->and(Period::preset('30d')->dayCount())->toBe(30)
            ->and(Period::preset('month')->from->format('Y-m-d'))->toBe('2026-12-01')
            ->and(Period::preset('last_month')->from->format('Y-m-d'))->toBe('2026-11-01')
            ->and(Period::preset('last_month')->to->format('Y-m-d'))->toBe('2026-11-30')
            ->and(Period::fromFilters(['preset' => 'custom', 'from' => '2026-12-01', 'until' => '2026-12-03'])->dayCount())->toBe(3)
            ->and(Period::fromFilters(['preset' => 'lixo'])->dayCount())->toBe(7)
            ->and(Period::fromFilters(null)->dayCount())->toBe(7);
    });
});

it('calcula os indicadores só com pedidos do período', function () {
    dashOrder($this->store, 'completed', '2026-12-15 10:00');
    dashOrder($this->store, 'completed', '2026-12-16 10:00');
    dashOrder($this->store, 'rejected', '2026-12-16 11:00');
    dashOrder($this->store, 'cancelled', '2026-12-17 11:00');
    dashOrder($this->store, 'pending_partner', '2026-12-18 11:00');
    dashOrder($this->store, 'completed', '2026-12-01 10:00'); // fora do período

    $k = $this->metrics->kpis($this->period, null);

    expect($k['orders'])->toBe(5)
        ->and($k['completed'])->toBe(2)
        ->and($k['rejected'])->toBe(1)
        ->and($k['cancelled'])->toBe(1)
        ->and($k['sales_minor'])->toBe(140000)
        ->and($k['commission_minor'])->toBe(14000)
        // Comissão 7 000 + parte da Yafika na entrega (15 782 - 12 626 = 3 156), por pedido concluído.
        ->and($k['revenue_minor'])->toBe(2 * (7000 + 3156))
        ->and($k['avg_ticket_minor'])->toBe(70000)
        // 2 perdidos em 4 fechados (2 concluídos + 1 recusado + 1 cancelado) = 50 %.
        ->and($k['cancellation_bps'])->toBe(5000);
});

it('limita às lojas dadas e uma lista vazia não devolve nada', function () {
    dashOrder($this->store, 'completed', '2026-12-15 10:00');
    dashOrder($this->other, 'completed', '2026-12-15 10:00');

    expect($this->metrics->kpis($this->period, [$this->store->id])['orders'])->toBe(1)
        ->and($this->metrics->kpis($this->period, [])['orders'])->toBe(0)
        ->and($this->metrics->kpis($this->period, null)['orders'])->toBe(2);
});

it('o dia conta-se em Maputo: 23:30 de Maputo ainda é desse dia', function () {
    dashOrder($this->store, 'completed', '2026-12-14 23:30'); // 21:30 UTC do mesmo dia
    dashOrder($this->store, 'completed', '2026-12-13 23:30'); // dia anterior

    expect($this->metrics->kpis($this->period, null)['orders'])->toBe(1);
});

it('a variação face ao período anterior vem em pontos-base', function () {
    expect($this->metrics->change(150, 100))->toBe(5000)
        ->and($this->metrics->change(50, 100))->toBe(-5000)
        ->and($this->metrics->change(10, 0))->toBeNull()
        ->and($this->metrics->change(null, 10))->toBeNull()
        ->and($this->metrics->change(0, 100))->toBe(-10000);
});

it('devolve a série por dia com os dias vazios a zero', function () {
    dashOrder($this->store, 'completed', '2026-12-15 10:00');
    dashOrder($this->store, 'completed', '2026-12-15 12:00');
    dashOrder($this->store, 'rejected', '2026-12-17 12:00');

    $d = $this->metrics->daily($this->period, null);

    expect($d['dates'])->toHaveCount(7)
        ->and($d['labels'][0])->toBe('14/12')
        ->and($d['orders'])->toBe([0, 2, 0, 1, 0, 0, 0])
        ->and($d['completed'])->toBe([0, 2, 0, 0, 0, 0, 0])
        ->and($d['sales_minor'][1])->toBe(140000);
});

it('conta os pedidos por hora de Maputo', function () {
    dashOrder($this->store, 'completed', '2026-12-15 12:10');
    dashOrder($this->store, 'completed', '2026-12-16 12:50');
    dashOrder($this->store, 'completed', '2026-12-16 19:00');

    $h = $this->metrics->byHour($this->period, null);

    expect($h)->toHaveCount(24)->and($h[12])->toBe(2)->and($h[19])->toBe(1)->and(array_sum($h))->toBe(3);
});

it('conta por estado e por forma de pagamento', function () {
    dashOrder($this->store, 'completed', '2026-12-15 10:00');
    dashOrder($this->store, 'completed', '2026-12-15 11:00', ['payment_method' => PaymentMethod::Cash->value]);
    dashOrder($this->store, 'cancelled', '2026-12-15 12:00');

    expect($this->metrics->byStatus($this->period, null))->toBe(['completed' => 2, 'cancelled' => 1])
        ->and($this->metrics->byPayment($this->period, null))->toBe(['direct' => 2, 'cash' => 1]);
});

it('ordena as lojas por vendas e dá a taxa de perdidos e a avaliação', function () {
    dashOrder($this->store, 'completed', '2026-12-15 10:00');
    dashOrder($this->store, 'completed', '2026-12-15 11:00');
    $lost = dashOrder($this->other, 'rejected', '2026-12-15 12:00');
    $done = dashOrder($this->other, 'completed', '2026-12-15 13:00');

    Rating::query()->create([
        'order_id' => $done->id, 'user_id' => $done->user_id, 'store_id' => $this->other->id,
        'store_rating' => 4, 'created_at' => now(),
    ]);

    $top = $this->metrics->topStores($this->period, null);

    expect($top[0]['name'])->toBe('Maputo Food')
        ->and($top[0]['sales_minor'])->toBe(140000)
        ->and($top[0]['lost_bps'])->toBe(0)
        ->and($top[0]['rating_x100'])->toBeNull()
        ->and($top[1]['name'])->toBe('Padaria Central')
        ->and($top[1]['lost_bps'])->toBe(5000)
        ->and($top[1]['rating_x100'])->toBe(400)
        ->and($this->metrics->kpis($this->period, null)['rating_x100'])->toBe(400);

    expect($lost->id)->not->toBe($done->id);
});

it('os produtos mais vendidos contam só pedidos concluídos', function () {
    $done = dashOrder($this->store, 'completed', '2026-12-15 10:00');
    $cancelled = dashOrder($this->store, 'cancelled', '2026-12-15 11:00');

    foreach ([[$done, 'Pizza', 3, 90000], [$done, 'Sumo', 1, 5000], [$cancelled, 'Pizza', 9, 270000]] as [$order, $name, $qty, $total]) {
        OrderItem::query()->create([
            'order_id' => $order->id, 'name' => $name, 'quantity' => $qty, 'base_price_minor' => intdiv($total, $qty),
            'options' => [], 'unit_price_minor' => intdiv($total, $qty), 'line_total_minor' => $total,
        ]);
    }

    $top = $this->metrics->topProducts($this->period, [$this->store->id]);

    expect($top)->toBe([
        ['name' => 'Pizza', 'quantity' => 3, 'sales_minor' => 90000],
        ['name' => 'Sumo', 'quantity' => 1, 'sales_minor' => 5000],
    ]);
});

it('conta clientes novos pelo primeiro pedido', function () {
    $customer = User::factory()->create();
    dashOrder($this->store, 'completed', '2026-12-01 10:00', ['user_id' => $customer->id]);
    dashOrder($this->store, 'completed', '2026-12-15 10:00', ['user_id' => $customer->id]); // já era cliente
    dashOrder($this->store, 'completed', '2026-12-16 10:00'); // cliente novo
    dashOrder($this->store, 'completed', '2026-12-16 11:00'); // outro cliente novo

    expect($this->metrics->kpis($this->period, null)['new_customers'])->toBe(2)
        ->and($this->metrics->daily($this->period, null)['new_customers'])->toBe([0, 0, 2, 0, 0, 0, 0]);
});

it('dá o tempo médio até à entrega e as entregas por atribuir', function () {
    $order = dashOrder($this->store, 'completed', '2026-12-15 10:00');
    Delivery::factory()->create([
        'order_id' => $order->id, 'status' => 'delivered', 'courier_id' => User::factory()->create()->id,
        'assigned_at' => CarbonImmutable::parse('2026-12-15 10:05', 'Africa/Maputo')->utc(),
        'delivered_at' => CarbonImmutable::parse('2026-12-15 10:45', 'Africa/Maputo')->utc(),
    ]);
    $waiting = dashOrder($this->store, 'ready_for_pickup', '2026-12-20 11:00');
    Delivery::factory()->create(['order_id' => $waiting->id, 'status' => 'unassigned', 'created_at' => now()->subMinutes(30)]);

    expect($this->metrics->kpis($this->period, null)['avg_delivery_minutes'])->toBe(45)
        ->and($this->metrics->realtime())->toMatchArray(['unassigned' => 1, 'unassigned_late' => 1, 'active_orders' => 1])
        ->and($this->metrics->topCouriers($this->period)[0])->toMatchArray(['deliveries' => 1, 'avg_minutes' => 40]);
});

it('a fila da loja conta pedidos por aceitar e pagamentos por confirmar', function () {
    dashOrder($this->store, 'pending_partner', '2026-12-20 10:00');
    dashOrder($this->store, 'preparing', '2026-12-20 10:30');
    dashOrder($this->other, 'pending_partner', '2026-12-20 10:00');

    expect($this->metrics->storeQueue([$this->store->id]))->toBe(['to_accept' => 1, 'payments_to_confirm' => 0, 'preparing' => 1]);
});

it('lista os produtos à venda que não venderam no período', function () {
    $sold = App\Models\Product::factory()->create(['store_id' => $this->store->id, 'name' => 'Pizza']);
    App\Models\Product::factory()->create(['store_id' => $this->store->id, 'name' => 'Bolo']);
    $order = dashOrder($this->store, 'completed', '2026-12-15 10:00');
    OrderItem::query()->create([
        'order_id' => $order->id, 'product_id' => $sold->id, 'name' => 'Pizza', 'quantity' => 1, 'base_price_minor' => 1000,
        'options' => [], 'unit_price_minor' => 1000, 'line_total_minor' => 1000,
    ]);

    expect($this->metrics->unsoldProducts($this->period, [$this->store->id]))->toBe(['Bolo']);
});
