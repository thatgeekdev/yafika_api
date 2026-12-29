<?php

use App\Enums\DeliveryStatus;
use App\Enums\RoleName;
use App\Filament\Pages\DispatchConsole;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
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
