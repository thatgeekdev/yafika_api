<?php

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\City;
use App\Models\DeliveryQuote;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\Orders\OrderPlacementService;
use App\Services\Orders\OrderTransitionService;
use Tests\Concurrency\Parallel;

/**
 * Cotação dentro de um mundo válido: loja aberta, zona activa e produto disponível.
 */
function quoteInOpenWorld(): DeliveryQuote
{
    $city = City::factory()->active()->create();
    ServiceZone::factory()->create(['city_id' => $city->id]);

    $store = Store::factory()->create(['city_id' => $city->id, 'latitude' => -19.83, 'longitude' => 34.85]);
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create(['store_id' => $store->id, 'day_of_week' => $day, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
    }

    $product = Product::factory()->create(['store_id' => $store->id, 'price_minor' => 35000]);

    $quote = DeliveryQuote::factory()->create([
        'store_id' => $store->id,
        'items' => [[
            'product_id' => $product->id, 'name' => $product->name, 'quantity' => 2,
            'base_price_minor' => 35000, 'options' => [], 'unit_price_minor' => 35000, 'line_total_minor' => 70000,
        ]],
    ]);

    return $quote;
}

/*
| Provas com processos reais em paralelo (pcntl_fork) contra o PostgreSQL:
| o que a transacção e o bloqueio de linhas garantem, e que uma transacção de
| teste a fingir não consegue mostrar.
*/

beforeEach(function () {
    if (! Parallel::available()) {
        $this->markTestSkipped('pcntl não está disponível.');
    }

    Parallel::cleanDatabase();
});

afterEach(function () {
    if (Parallel::available()) {
        Parallel::cleanDatabase();
    }
});

it('lets only one of two parallel orders with the same quote through', function () {
    $quote = quoteInOpenWorld();
    $user = $quote->user;

    $job = fn (string $key) => function () use ($user, $quote, $key) {
        $placed = app(OrderPlacementService::class)->place($user, $key, $quote->id, PaymentMethod::Cash, null);

        return ['order' => $placed->order->id, 'replayed' => $placed->replayed];
    };

    [$a, $b] = Parallel::run([$job('chave-paralela-A1'), $job('chave-paralela-B2')]);

    $winners = array_filter([$a, $b], fn ($r) => $r['ok']);
    $losers = array_filter([$a, $b], fn ($r) => ! $r['ok']);

    expect($winners)->toHaveCount(1)
        ->and($losers)->toHaveCount(1)
        ->and(array_values($losers)[0]['code'])->toBe('quote_already_used')
        ->and(Order::query()->count())->toBe(1)
        ->and(OrderStatusHistory::query()->count())->toBe(1);
});

it('creates a single order when the same request arrives twice at once', function () {
    $quote = quoteInOpenWorld();
    $user = $quote->user;

    $job = fn () => function () use ($user, $quote) {
        $placed = app(OrderPlacementService::class)->place($user, 'mesma-chave-paralela', $quote->id, PaymentMethod::Cash, null);

        return ['order' => $placed->order->id, 'replayed' => $placed->replayed];
    };

    $results = Parallel::run([$job(), $job(), $job()]);

    expect(array_column($results, 'ok'))->each->toBeTrue();

    $ids = array_unique(array_map(fn ($r) => $r['value']['order'], $results));
    $replays = count(array_filter($results, fn ($r) => $r['value']['replayed']));

    expect($ids)->toHaveCount(1)
        ->and($replays)->toBe(2)
        ->and(Order::query()->count())->toBe(1);
});

it('applies only one of two conflicting transitions', function () {
    $order = Order::factory()->create();
    $staff = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $order->store_id, 'user_id' => $staff->id]);
    $customer = $order->customer;

    [$accept, $cancel] = Parallel::run([
        function () use ($order, $staff) {
            app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $staff);

            return 'accepted';
        },
        function () use ($order, $customer) {
            app(OrderTransitionService::class)->transition($order, OrderStatus::Cancelled, OrderActor::Customer, $customer, 'Mudei de ideias');

            return 'cancelled';
        },
    ]);

    // Ou a loja aceitou primeiro (e o cliente já não pode cancelar) ou o cliente cancelou primeiro
    // (e a loja já não pode aceitar). Nunca os dois, e o histórico conta uma só mudança.
    expect(count(array_filter([$accept, $cancel], fn ($r) => $r['ok'])))->toBe(1);

    $final = $order->fresh()->status;
    $history = OrderStatusHistory::query()->where('order_id', $order->id)->get();

    expect($history)->toHaveCount(1)
        ->and($history->first()->to_status)->toBe($final)
        ->and([OrderStatus::Accepted, OrderStatus::Cancelled])->toContain($final);

    $loser = $accept['ok'] ? $cancel : $accept;
    expect($loser['code'])->toBe('invalid_order_transition');
});

it('does not double-accept an order that two staff members accept together', function () {
    $order = Order::factory()->create();
    $one = User::factory()->create();
    $two = User::factory()->create();
    StoreMember::factory()->create(['store_id' => $order->store_id, 'user_id' => $one->id]);
    StoreMember::factory()->create(['store_id' => $order->store_id, 'user_id' => $two->id]);

    $accept = fn (User $user) => function () use ($order, $user) {
        app(OrderTransitionService::class)->transition($order, OrderStatus::Accepted, OrderActor::Partner, $user);

        return 'ok';
    };

    $results = Parallel::run([$accept($one), $accept($two)]);

    expect(count(array_filter($results, fn ($r) => $r['ok'])))->toBe(1)
        ->and(OrderStatusHistory::query()->where('order_id', $order->id)->count())->toBe(1);
});
