<?php

use App\Enums\DeliveryStatus;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Media\ImageStore;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->order = Order::factory()->create();
    $this->customer = $this->order->customer;
    $this->courier = approvedCourier();
    CourierPresence::query()->create([
        'user_id' => $this->courier->id, 'is_online' => true, 'latitude' => -19.84, 'longitude' => 34.85,
        'located_at' => now(), 'online_since' => now(),
    ]);
    $this->delivery = Delivery::factory()->assignedTo($this->courier)->create([
        'order_id' => $this->order->id, 'status' => DeliveryStatus::PickedUp, 'code_encrypted' => Crypt::encryptString('4821'),
    ]);
    Sanctum::actingAs($this->customer);
});

it('shows the courier, position and code while the delivery is active', function () {
    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")
        ->assertOk()
        ->assertJsonPath('data.status', 'picked_up')
        ->assertJsonPath('data.courier.name', $this->courier->name)
        ->assertJsonPath('data.courier.phone', $this->courier->phone)
        ->assertJsonPath('data.courier.position.latitude', -19.84)
        ->assertJsonPath('data.code', '4821');
});

it('drops a stale position', function () {
    CourierPresence::query()->whereKey($this->courier->id)->update(['located_at' => now()->subMinutes(30)]);

    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertOk()->assertJsonPath('data.courier.position', null);
});

it('hides courier contact and code once the delivery is finished', function () {
    $this->delivery->forceFill(['status' => DeliveryStatus::Delivered, 'delivered_at' => now()])->save();

    $response = $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertOk()->assertJsonPath('data.courier', null)->assertJsonPath('data.code', null);

    expect($response->getContent())->not->toContain('4821')->and($response->getContent())->not->toContain($this->courier->phone);
});

it('is the customer only: others get 404, and so does an order without delivery', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertNotFound();

    Sanctum::actingAs($this->courier);
    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertNotFound();

    $lonely = Order::factory()->create();
    Sanctum::actingAs($lonely->customer);
    $this->getJson("/api/v1/orders/{$lonely->id}/delivery")->assertNotFound()->assertJsonPath('error.code', 'delivery_not_found');
});

it('does not show a waiting delivery any courier', function () {
    $this->delivery->forceFill(['status' => DeliveryStatus::Unassigned, 'courier_id' => null, 'assigned_at' => null])->save();

    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertOk()->assertJsonPath('data.courier', null)->assertJsonPath('data.status', 'unassigned');
});

it('shows the courier photo while the delivery is active and none when there is no photo', function () {
    $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertOk()->assertJsonPath('data.courier.avatar_url', null);

    $ref = app(ImageStore::class)->store(imagePngBytes(200, 200), $this->courier, 512, true)->reference();
    $this->courier->forceFill(['avatar_path' => $ref])->save();

    $url = $this->getJson("/api/v1/orders/{$this->order->id}/delivery")->assertOk()->json('data.courier.avatar_url');

    expect($url)->toContain('/media/');
});
