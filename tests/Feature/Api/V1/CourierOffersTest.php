<?php

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\Delivery\OfferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

function offerTo(User $courier, ?Delivery $delivery = null, int $seconds = 60): DeliveryOffer
{
    $delivery ??= Delivery::factory()->create();
    app(DeliveryService::class)->transition($delivery, DeliveryStatus::Offered);

    return DeliveryOffer::query()->create([
        'delivery_id' => $delivery->id, 'courier_id' => $courier->id, 'expires_at' => now()->addSeconds($seconds),
    ]);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->courier = approvedCourier();
    CourierPresence::query()->create(['user_id' => $this->courier->id, 'is_online' => true, 'online_since' => now()]);
    Sanctum::actingAs($this->courier);
});

it('lists my pending offers without the customer exact address or phone', function () {
    $offer = offerTo($this->courier);
    offerTo(approvedCourier()); // de outro entregador
    offerTo($this->courier, null, -5); // expirada

    $response = $this->getJson('/api/v1/courier/offers')->assertOk()->assertJsonCount(1, 'data');

    expect($response->json('data.0.id'))->toBe($offer->id)
        ->and($response->json('data.0'))->not->toHaveKeys(['destination_reference_point', 'customer_phone', 'code'])
        ->and(json_encode($response->json()))->not->toContain('reference_point');
});

it('accepts an offer and becomes the assigned courier', function () {
    $offer = offerTo($this->courier);

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

    $delivery = $offer->delivery->fresh();
    expect($delivery->status)->toBe(DeliveryStatus::Assigned)
        ->and($delivery->courier_id)->toBe($this->courier->id)
        ->and($delivery->assigned_at)->not->toBeNull();
});

it('refuses to accept an expired offer', function () {
    $offer = offerTo($this->courier, null, -1);

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")
        ->assertStatus(409)->assertJsonPath('error.code', 'offer_expired');

    expect($offer->delivery->fresh()->status)->toBe(DeliveryStatus::Offered);
});

it('refuses to accept while offline', function () {
    $offer = offerTo($this->courier);
    CourierPresence::query()->whereKey($this->courier->id)->update(['is_online' => false]);

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")
        ->assertStatus(409)->assertJsonPath('error.code', 'courier_offline');
});

it('refuses to accept while another delivery is in progress', function () {
    $offer = offerTo($this->courier);
    Delivery::factory()->assignedTo($this->courier)->create();

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")
        ->assertStatus(409)->assertJsonPath('error.code', 'courier_busy');
});

it('cannot answer someone else offer', function () {
    $offer = offerTo(approvedCourier());

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")->assertNotFound();
    $this->postJson("/api/v1/courier/offers/{$offer->id}/decline")->assertNotFound();
});

it('sends the delivery back to the queue when declined, and cannot answer twice', function () {
    $offer = offerTo($this->courier);

    $this->postJson("/api/v1/courier/offers/{$offer->id}/decline")->assertOk()->assertJsonPath('data.status', 'declined');

    expect($offer->delivery->fresh()->status)->toBe(DeliveryStatus::Unassigned);

    $this->postJson("/api/v1/courier/offers/{$offer->id}/accept")
        ->assertStatus(409)->assertJsonPath('error.code', 'offer_no_longer_available');
});

it('expires overdue offers and puts the delivery back in the queue', function () {
    $late = offerTo($this->courier, null, -10);
    $fresh = offerTo(approvedCourier(), null, 50);

    $this->artisan('deliveries:expire-offers')->assertSuccessful();

    expect($late->fresh()->status)->toBe(OfferStatus::Expired)
        ->and($late->delivery->fresh()->status)->toBe(DeliveryStatus::Unassigned)
        ->and($fresh->fresh()->status)->toBe(OfferStatus::Pending)
        ->and(app(OfferService::class)->expireOverdue())->toBe(0);
});
