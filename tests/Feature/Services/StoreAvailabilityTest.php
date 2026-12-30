<?php

use App\Models\City;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreHourException;
use App\Services\Stores\StoreAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Dezembro de 2026: segunda 14, sexta 25 (Natal), domingo 13 e 20.

function hours(Store $store, int $day, string $opens, string $closes): void
{
    StoreHour::factory()->create([
        'store_id' => $store->id,
        'day_of_week' => $day,
        'opens_at' => $opens,
        'closes_at' => $closes,
    ]);
}

function openAt(Store $store, string $local, string $tz = 'Africa/Maputo'): bool
{
    return app(StoreAvailability::class)->isOpenAt($store->fresh(), CarbonImmutable::parse($local, $tz));
}

it('is open inside the weekly hours and closed outside, opening inclusive and closing exclusive', function () {
    $store = Store::factory()->create();
    hours($store, 1, '08:00:00', '20:00:00'); // segunda

    expect(openAt($store, '2026-12-14 07:59'))->toBeFalse()
        ->and(openAt($store, '2026-12-14 08:00'))->toBeTrue()
        ->and(openAt($store, '2026-12-14 13:00'))->toBeTrue()
        ->and(openAt($store, '2026-12-14 19:59'))->toBeTrue()
        ->and(openAt($store, '2026-12-14 20:00'))->toBeFalse();
});

it('is closed on days without hours', function () {
    $store = Store::factory()->create();
    hours($store, 1, '08:00:00', '20:00:00');

    expect(openAt($store, '2026-12-15 12:00'))->toBeFalse(); // terça
});

it('keeps two windows in the same day, such as lunch and dinner', function () {
    $store = Store::factory()->create();
    hours($store, 1, '11:00:00', '15:00:00');
    hours($store, 1, '18:00:00', '23:00:00');

    expect(openAt($store, '2026-12-14 12:00'))->toBeTrue()
        ->and(openAt($store, '2026-12-14 16:30'))->toBeFalse()
        ->and(openAt($store, '2026-12-14 19:00'))->toBeTrue();
});

it('stays open after midnight when the window closes the next day', function () {
    $store = Store::factory()->create();
    hours($store, 5, '18:00:00', '02:00:00'); // sexta 18:00 → sábado 02:00

    expect(openAt($store, '2026-12-25 17:59'))->toBeFalse()
        ->and(openAt($store, '2026-12-25 23:30'))->toBeTrue()
        ->and(openAt($store, '2026-12-26 00:30'))->toBeTrue()  // sábado de madrugada
        ->and(openAt($store, '2026-12-26 01:59'))->toBeTrue()
        ->and(openAt($store, '2026-12-26 02:00'))->toBeFalse()
        ->and(openAt($store, '2026-12-26 12:00'))->toBeFalse();
});

it('carries a Sunday night window over to Monday morning', function () {
    $store = Store::factory()->create();
    hours($store, 7, '20:00:00', '03:00:00'); // domingo → segunda

    expect(openAt($store, '2026-12-14 02:00'))->toBeTrue()   // segunda 14 de madrugada
        ->and(openAt($store, '2026-12-14 03:00'))->toBeFalse();
});

it('treats a closing time of midnight as the end of the day', function () {
    $store = Store::factory()->create();
    hours($store, 1, '18:00:00', '00:00:00');

    expect(openAt($store, '2026-12-14 23:59'))->toBeTrue()
        ->and(openAt($store, '2026-12-15 00:00'))->toBeFalse();
});

it('closes the whole day on a holiday', function () {
    $store = Store::factory()->create();
    hours($store, 5, '08:00:00', '20:00:00'); // sexta
    StoreHourException::factory()->create(['store_id' => $store->id, 'date' => '2026-12-25']);

    expect(openAt($store, '2026-12-25 12:00'))->toBeFalse()
        ->and(openAt($store, '2026-12-18 12:00'))->toBeTrue(); // a sexta anterior continua normal
});

it('uses special hours instead of the weekly hours on that day', function () {
    $store = Store::factory()->create();
    hours($store, 5, '08:00:00', '20:00:00');
    StoreHourException::factory()->specialHours('10:00:00', '14:00:00')->create([
        'store_id' => $store->id,
        'date' => '2026-12-25',
        'reason' => 'Horário de feriado',
    ]);

    expect(openAt($store, '2026-12-25 09:00'))->toBeFalse()
        ->and(openAt($store, '2026-12-25 11:00'))->toBeTrue()
        ->and(openAt($store, '2026-12-25 15:00'))->toBeFalse();
});

it('lets a night window that began before a holiday finish, but not one that began on a closed day', function () {
    $store = Store::factory()->create();
    hours($store, 4, '18:00:00', '02:00:00'); // quinta 24 → sexta 25 de madrugada
    StoreHourException::factory()->create(['store_id' => $store->id, 'date' => '2026-12-25']);

    expect(openAt($store, '2026-12-25 01:00'))->toBeTrue(); // começou na quinta, que abriu

    StoreHourException::factory()->create(['store_id' => $store->id, 'date' => '2026-12-24']);

    expect(openAt($store->fresh(), '2026-12-25 01:00'))->toBeFalse(); // a quinta estava fechada
});

it('reads the time in the city time zone, not in UTC', function () {
    $store = Store::factory()->create();
    hours($store, 1, '08:00:00', '19:00:00');

    // 17:30 UTC são 19:30 em Maputo: fechada. 16:30 UTC são 18:30: aberta.
    expect(openAt($store, '2026-12-14 17:30', 'UTC'))->toBeFalse()
        ->and(openAt($store, '2026-12-14 16:30', 'UTC'))->toBeTrue();

    // Uma cidade noutro fuso muda o resultado para o mesmo instante UTC.
    $utcCity = City::factory()->active()->create(['timezone' => 'UTC']);
    $other = Store::factory()->create(['city_id' => $utcCity->id]);
    hours($other, 1, '08:00:00', '19:00:00');

    expect(openAt($other, '2026-12-14 17:30', 'UTC'))->toBeTrue();
});

it('accepts orders only when open, published and not paused', function () {
    $service = app(StoreAvailability::class);
    $at = CarbonImmutable::parse('2026-12-14 12:00', 'Africa/Maputo');

    $open = Store::factory()->create();
    hours($open, 1, '08:00:00', '20:00:00');

    $paused = Store::factory()->paused()->create();
    hours($paused, 1, '08:00:00', '20:00:00');

    $unpublished = Store::factory()->unpublished()->create();
    hours($unpublished, 1, '08:00:00', '20:00:00');

    $closed = Store::factory()->create();
    hours($closed, 1, '14:00:00', '20:00:00');

    expect($service->isAcceptingOrders($open->fresh(), $at))->toBeTrue()
        ->and($service->isAcceptingOrders($paused->fresh(), $at))->toBeFalse()
        ->and($service->isAcceptingOrders($unpublished->fresh(), $at))->toBeFalse()
        ->and($service->isAcceptingOrders($closed->fresh(), $at))->toBeFalse();
});

it('is closed when the store has no hours at all', function () {
    expect(openAt(Store::factory()->create(), '2026-12-14 12:00'))->toBeFalse();
});

it('refuses impossible hours in the database', function () {
    $store = Store::factory()->create();

    $violates = fn (Closure $callback) => expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);

    $violates(fn () => hours($store, 8, '08:00:00', '20:00:00'));
    $violates(fn () => hours($store, 0, '08:00:00', '20:00:00'));
    $violates(fn () => hours($store, 1, '08:00:00', '08:00:00'));

    hours($store, 1, '08:00:00', '20:00:00');
    $violates(fn () => hours($store, 1, '08:00:00', '22:00:00')); // mesma abertura duas vezes

    // Feriado com horas, horário especial sem horas e dois registos para o mesmo dia.
    $violates(fn () => StoreHourException::factory()->create([
        'store_id' => $store->id, 'date' => '2026-12-25', 'is_closed' => true, 'opens_at' => '08:00:00', 'closes_at' => '12:00:00',
    ]));
    $violates(fn () => StoreHourException::factory()->create([
        'store_id' => $store->id, 'date' => '2026-12-26', 'is_closed' => false, 'opens_at' => null, 'closes_at' => null,
    ]));

    StoreHourException::factory()->create(['store_id' => $store->id, 'date' => '2026-12-27']);
    $violates(fn () => StoreHourException::factory()->create(['store_id' => $store->id, 'date' => '2026-12-27']));
});
