<?php

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\Delivery\DispatchService;
use App\Services\Delivery\OfferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concurrency\Parallel;

/*
| Provas com processos reais em paralelo: uma entrega nunca fica com dois
| entregadores e um entregador nunca fica com duas entregas.
*/

function onlineApprovedCourier(): User
{
    $courier = approvedCourier();
    CourierPresence::query()->create(['user_id' => $courier->id, 'is_online' => true, 'online_since' => now()]);

    return $courier;
}

function pendingOffer(User $courier, Delivery $delivery): DeliveryOffer
{
    app(DeliveryService::class)->transition($delivery, DeliveryStatus::Offered);

    return DeliveryOffer::query()->create([
        'delivery_id' => $delivery->id, 'courier_id' => $courier->id, 'expires_at' => now()->addMinutes(5),
    ]);
}

beforeEach(function () {
    if (! Parallel::available()) {
        $this->markTestSkipped('pcntl não está disponível.');
    }

    Parallel::cleanDatabase();
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(function () {
    if (Parallel::available()) {
        Parallel::cleanDatabase();
    }
});

it('lets only one of two simultaneous accepts of the same offer through', function () {
    $courier = onlineApprovedCourier();
    $delivery = Delivery::factory()->create();
    $offer = pendingOffer($courier, $delivery);

    $job = fn () => function () use ($courier, $offer) {
        return app(OfferService::class)->accept($courier, $offer->id)->id;
    };

    $results = Parallel::run([$job(), $job(), $job()]);

    $ok = array_filter($results, fn ($r) => $r['ok']);

    expect($ok)->toHaveCount(1)
        ->and(Delivery::query()->whereKey($delivery->id)->value('status'))->toBe(DeliveryStatus::Assigned)
        ->and(Delivery::query()->where('courier_id', $courier->id)->count())->toBe(1);
});

it('gives a courier with two pending offers only one delivery', function () {
    $courier = onlineApprovedCourier();
    $first = pendingOffer($courier, Delivery::factory()->create());
    // A segunda oferta entra por baixo do DispatchService (que a recusaria) para testar a última barreira.
    $second = pendingOffer($courier, Delivery::factory()->create());

    $results = Parallel::run([
        fn () => app(OfferService::class)->accept($courier, $first->id)->id,
        fn () => app(OfferService::class)->accept($courier, $second->id)->id,
    ]);

    expect(array_filter($results, fn ($r) => $r['ok']))->toHaveCount(1)
        ->and(Delivery::query()->where('courier_id', $courier->id)->whereIn('status', DeliveryStatus::activeValues())->count())->toBe(1);

    // A perdedora fica à espera: nunca atribuída a ninguém.
    expect(Delivery::query()->whereNull('courier_id')->count())->toBe(1);
});

it('creates only one pending offer when two operators offer the same delivery', function () {
    $operator = User::factory()->create();
    $a = onlineApprovedCourier();
    $b = onlineApprovedCourier();
    $delivery = Delivery::factory()->create();

    $results = Parallel::run([
        fn () => app(DispatchService::class)->offer($operator, $delivery, $a)->id,
        fn () => app(DispatchService::class)->offer($operator, $delivery, $b)->id,
    ]);

    expect(array_filter($results, fn ($r) => $r['ok']))->toHaveCount(1)
        ->and(DeliveryOffer::query()->where('status', OfferStatus::Pending->value)->count())->toBe(1)
        ->and(Delivery::query()->whereKey($delivery->id)->value('status'))->toBe(DeliveryStatus::Offered);
});

it('lets the expiry job and an accept race without losing the delivery', function () {
    $courier = onlineApprovedCourier();
    $delivery = Delivery::factory()->create();
    $offer = pendingOffer($courier, $delivery);
    DeliveryOffer::query()->whereKey($offer->id)->update(['expires_at' => now()->subSecond()]);

    Parallel::run([
        fn () => app(OfferService::class)->expireOverdue(),
        fn () => app(OfferService::class)->accept($courier, $offer->id)->id,
    ]);

    // Expirada: nunca atribuída, e de volta à fila.
    expect(Delivery::query()->whereKey($delivery->id)->value('status'))->toBe(DeliveryStatus::Unassigned)
        ->and(Delivery::query()->whereKey($delivery->id)->value('courier_id'))->toBeNull();
});
