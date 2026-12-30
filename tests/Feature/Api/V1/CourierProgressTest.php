<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    Sanctum::actingAs($this->courier);
    $this->order = Order::factory()->create(['status' => OrderStatus::Preparing]);
    $this->delivery = Delivery::factory()->assignedTo($this->courier)->create(['order_id' => $this->order->id]);
});

it('walks through the steps in order', function () {
    $id = $this->delivery->id;

    $this->postJson("/api/v1/courier/deliveries/{$id}/arrived-store")->assertOk()->assertJsonPath('data.status', 'at_store');

    $this->order->forceFill(['status' => OrderStatus::ReadyForPickup])->save();

    $this->postJson("/api/v1/courier/deliveries/{$id}/picked-up")->assertOk()->assertJsonPath('data.status', 'picked_up');
    $this->postJson("/api/v1/courier/deliveries/{$id}/arrived-destination")->assertOk()->assertJsonPath('data.status', 'at_destination');
});

it('only lets the courier pick up when the store marked the order ready', function () {
    $id = $this->delivery->id;
    $this->postJson("/api/v1/courier/deliveries/{$id}/arrived-store")->assertOk();

    $this->postJson("/api/v1/courier/deliveries/{$id}/picked-up")
        ->assertStatus(409)->assertJsonPath('error.code', 'order_not_ready');

    expect($this->delivery->fresh()->status)->toBe(DeliveryStatus::AtStore);
});

it('does not skip steps', function () {
    $this->order->forceFill(['status' => OrderStatus::ReadyForPickup])->save();

    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/picked-up")
        ->assertStatus(409)->assertJsonPath('error.code', 'invalid_delivery_transition');
    $this->postJson("/api/v1/courier/deliveries/{$this->delivery->id}/arrived-destination")->assertStatus(409);
});

it('cannot move someone else delivery', function () {
    $other = Delivery::factory()->assignedTo(approvedCourier())->create();

    $this->postJson("/api/v1/courier/deliveries/{$other->id}/arrived-store")->assertNotFound();
    expect($other->fresh()->status)->toBe(DeliveryStatus::Assigned);
});

it('shows the active delivery with customer contact but never the code', function () {
    $this->delivery->forceFill(['code_encrypted' => Crypt::encryptString('4821')])->save();

    $response = $this->getJson('/api/v1/courier/deliveries/active')->assertOk();

    expect($response->json('data.id'))->toBe($this->delivery->id)
        ->and($response->json('data.customer.phone'))->toBe($this->order->customer->phone)
        ->and($response->json('data.destination.reference_point'))->not->toBeNull()
        ->and($response->getContent())->not->toContain('4821')
        ->and($response->getContent())->not->toContain('code');
});

it('returns null once the delivery is finished', function () {
    $this->delivery->forceFill(['status' => DeliveryStatus::Delivered, 'delivered_at' => now()])->save();

    $this->getJson('/api/v1/courier/deliveries/active')->assertOk()->assertJsonPath('data', null);
});
