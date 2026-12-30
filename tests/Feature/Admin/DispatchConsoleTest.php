<?php

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Enums\SettingKey;
use App\Filament\Pages\DispatchConsole;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\PlatformSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

function consoleCourier(float $lat, float $lng): User
{
    $courier = approvedCourier();
    CourierPresence::query()->create([
        'user_id' => $courier->id, 'is_online' => true, 'latitude' => $lat, 'longitude' => $lng,
        'located_at' => now(), 'online_since' => now(),
    ]);

    return $courier;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->operator = User::factory()->create()->assignRole(RoleName::Operador->value);
    $this->actingAs($this->operator);
});

it('shows unassigned deliveries and online free couriers nearest first', function () {
    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    $delivery = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id]);
    $near = consoleCourier(-19.831, 34.841);
    $far = consoleCourier(-19.90, 34.90);
    approvedCourier(); // offline

    $board = Livewire::test(DispatchConsole::class)->assertOk()->instance()->board();

    expect($board['waiting'])->toHaveCount(1)
        ->and($board['waiting'][0]['id'])->toBe($delivery->id)
        ->and($board['waiting'][0]['options'])->toHaveCount(2)
        ->and($board['waiting'][0]['options'][0]['id'])->toBe($near->id)
        ->and($board['waiting'][0]['options'][1]['id'])->toBe($far->id);
});

it('offers the delivery to the chosen courier', function () {
    $courier = consoleCourier(-19.83, 34.84);
    $delivery = Delivery::factory()->create();

    Livewire::test(DispatchConsole::class)
        ->set("choice.{$delivery->id}", $courier->id)
        ->call('offer', $delivery->id)
        ->assertNotified();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Offered)
        ->and(DeliveryOffer::query()->sole()->courier_id)->toBe($courier->id);

    $board = Livewire::test(DispatchConsole::class)->instance()->board();
    expect($board['waiting'])->toBeEmpty()->and($board['offered'])->toHaveCount(1)->and($board['couriers'])->toBeEmpty();
});

it('refuses to offer without choosing a courier', function () {
    $delivery = Delivery::factory()->create();

    Livewire::test(DispatchConsole::class)->call('offer', $delivery->id)->assertNotified();

    expect(DeliveryOffer::query()->count())->toBe(0)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Unassigned);
});

it('does not let a courier that went offline receive the offer', function () {
    $courier = consoleCourier(-19.83, 34.84);
    $delivery = Delivery::factory()->create();
    CourierPresence::query()->whereKey($courier->id)->update(['is_online' => false]);

    Livewire::test(DispatchConsole::class)
        ->set("choice.{$delivery->id}", $courier->id)
        ->call('offer', $delivery->id)
        ->assertNotified();

    expect(DeliveryOffer::query()->count())->toBe(0);
});

it('is only for staff allowed to dispatch', function () {
    $partner = User::factory()->create()->assignRole(RoleName::Parceiro->value);
    $this->actingAs($partner);

    expect(DispatchConsole::canAccess())->toBeFalse();
    expect(DispatchConsole::canAccess())->not->toBe(true);

    $this->actingAs($this->operator);
    expect(DispatchConsole::canAccess())->toBeTrue();
});

it('marca a urgência pelo tempo de espera e resume o quadro', function () {
    $store = Store::factory()->create();
    $fresh = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id]);
    $warn = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id, 'created_at' => now()->subMinutes(6)]);
    $late = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id, 'created_at' => now()->subMinutes(15)]);

    $board = Livewire::test(DispatchConsole::class)->instance()->board();
    $byId = collect($board['waiting'])->keyBy('id');

    expect($byId[$fresh->id]['urgency'])->toBe('ok')
        ->and($byId[$warn->id]['urgency'])->toBe('warn')
        ->and($byId[$late->id]['urgency'])->toBe('late')
        ->and($board['summary']['waiting'])->toBe(3)
        ->and($board['summary']['late'])->toBe(1);
});

it('desenha o mapa com a loja, o cliente e os entregadores mais próximos', function () {
    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id, 'destination_latitude' => -19.84, 'destination_longitude' => 34.85])->id]);
    consoleCourier(-19.831, 34.841);

    $map = Livewire::test(DispatchConsole::class)->instance()->board()['waiting'][0]['map'];

    expect($map['points'])->toHaveCount(3)
        ->and(array_column($map['points'], 'type'))->toBe(['store', 'destination', 'courier'])
        ->and(collect($map['points'])->every(fn ($p) => $p['x'] >= 0 && $p['x'] <= 100 && $p['y'] >= 0 && $p['y'] <= 100))->toBeTrue();
});

it('mostra avaliação e entregas de hoje de cada entregador sugerido', function () {
    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id])->id]);
    $courier = consoleCourier(-19.831, 34.841);
    Delivery::factory()->create(['courier_id' => $courier->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);
    Delivery::factory()->create(['courier_id' => $courier->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()->subDays(3)]);

    $option = Livewire::test(DispatchConsole::class)->instance()->board()['waiting'][0]['options'][0];

    expect($option['deliveries_today'])->toBe(1)->and($option['rating'])->toBe('—');
});

it('bloqueia a oferta de numerário a quem já atingiu o limite', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    app(PlatformSettings::class)->set($admin, SettingKey::CashLimitMinor, 100000);

    $store = Store::factory()->create(['latitude' => -19.83, 'longitude' => 34.84]);
    $delivery = Delivery::factory()->create(['order_id' => Order::factory()->create(['store_id' => $store->id, 'payment_method' => PaymentMethod::Cash->value, 'total_minor' => 85782])->id]);
    $courier = consoleCourier(-19.831, 34.841);
    $done = Order::factory()->create(['payment_method' => PaymentMethod::Cash->value, 'total_minor' => 85782]);
    Delivery::factory()->create(['order_id' => $done->id, 'courier_id' => $courier->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);

    $option = Livewire::test(DispatchConsole::class)->instance()->board()['waiting'][0]['options'][0];
    expect($option['blocked'])->toBeTrue()->and($option['cash_held_minor'])->toBe(85782);

    Livewire::test(DispatchConsole::class)->call('offerTo', $delivery->id, $courier->id)->assertNotified();
    expect(DeliveryOffer::query()->count())->toBe(0);
});

it('oferece com um clique ao entregador sugerido', function () {
    $courier = consoleCourier(-19.83, 34.84);
    $delivery = Delivery::factory()->create();

    Livewire::test(DispatchConsole::class)->call('offerTo', $delivery->id, $courier->id)->assertNotified();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Offered)
        ->and(DeliveryOffer::query()->sole()->courier_id)->toBe($courier->id);
});

it('lista as entregas em curso com a etapa e o entregador', function () {
    $courier = consoleCourier(-19.83, 34.84);
    Delivery::factory()->assignedTo($courier)->withStatus(DeliveryStatus::PickedUp)->create();

    $board = Livewire::test(DispatchConsole::class)->instance()->board();

    expect($board['active'])->toHaveCount(1)
        ->and($board['active'][0]['stage'])->toBe('A caminho do cliente')
        ->and($board['active'][0]['step'])->toBe(3)
        ->and($board['active'][0]['courier'])->toBe($courier->name)
        ->and($board['summary']['busy'])->toBe(1)
        ->and($board['summary']['free'])->toBe(0);
});

it('a página inteira abre por HTTP', function () {
    $this->get('/admin/dispatch-console')->assertOk()->assertSee('Por atribuir');
});
