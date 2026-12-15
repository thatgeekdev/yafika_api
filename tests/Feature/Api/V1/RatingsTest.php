<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Rating;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

function deliveredOrder(?string $completedAt = null, bool $withCourier = true): Order
{
    $order = Order::factory()->create(['status' => OrderStatus::Completed, 'completed_at' => $completedAt ?? now()->subHour()]);

    if ($withCourier) {
        Delivery::factory()->assignedTo(approvedCourier())->create(['order_id' => $order->id, 'status' => DeliveryStatus::Delivered, 'delivered_at' => now()]);
    }

    return $order;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

describe('customer', function () {
    it('rates the store and the courier after the delivery', function () {
        $order = deliveredOrder();
        Sanctum::actingAs($order->customer);

        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 5, 'courier_rating' => 4, 'comment' => 'Tudo certo.'])
            ->assertCreated()->assertJsonPath('data.store_rating', 5)->assertJsonPath('data.courier_rating', 4);

        $rating = Rating::query()->sole();
        expect($rating->store_id)->toBe($order->store_id)
            ->and($rating->courier_id)->toBe(Delivery::query()->where('order_id', $order->id)->value('courier_id'));

        $this->getJson("/api/v1/orders/{$order->id}/rating")->assertOk()->assertJsonPath('data.comment', 'Tudo certo.');
    });

    it('can rate only the store', function () {
        $order = deliveredOrder();
        Sanctum::actingAs($order->customer);

        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 3])->assertCreated()->assertJsonPath('data.courier_rating', null);
        expect(Rating::query()->sole()->courier_id)->toBeNull();
    });

    it('answers 409 to a second rating of the same order', function () {
        $order = deliveredOrder();
        Sanctum::actingAs($order->customer);

        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 5])->assertCreated();
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 1])->assertStatus(409)->assertJsonPath('error.code', 'already_rated');

        expect(Rating::query()->count())->toBe(1);
    });

    it('only rates delivered orders, within seven days', function () {
        $open = Order::factory()->create(['status' => OrderStatus::Preparing]);
        Sanctum::actingAs($open->customer);
        $this->postJson("/api/v1/orders/{$open->id}/rating", ['store_rating' => 5])->assertStatus(409)->assertJsonPath('error.code', 'order_not_rateable');

        $old = deliveredOrder(now()->subDays(8)->toDateTimeString());
        Sanctum::actingAs($old->customer);
        $this->postJson("/api/v1/orders/{$old->id}/rating", ['store_rating' => 5])->assertStatus(409)->assertJsonPath('error.code', 'rating_window_closed');

        $recent = deliveredOrder(now()->subDays(6)->toDateTimeString());
        Sanctum::actingAs($recent->customer);
        $this->postJson("/api/v1/orders/{$recent->id}/rating", ['store_rating' => 5])->assertCreated();
    });

    it('validates the stars and refuses a courier rating when there was no courier', function () {
        $order = deliveredOrder(withCourier: false);
        Sanctum::actingAs($order->customer);

        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 0])->assertStatus(422);
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 6])->assertStatus(422);
        $this->postJson("/api/v1/orders/{$order->id}/rating", [])->assertStatus(422);
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 4, 'courier_rating' => 5])->assertStatus(422)->assertJsonPath('error.code', 'no_courier_to_rate');
    });

    it('cannot rate or read the rating of someone else\'s order', function () {
        $order = deliveredOrder();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/orders/{$order->id}/rating", ['store_rating' => 5])->assertNotFound();
        $this->getJson("/api/v1/orders/{$order->id}/rating")->assertNotFound();
    });

    it('enforces one rating and the star range in the database', function () {
        $order = deliveredOrder();
        $base = ['order_id' => $order->id, 'user_id' => $order->user_id, 'store_id' => $order->store_id, 'created_at' => now()];

        expect(fn () => DB::table('ratings')->insert($base + ['store_rating' => 9]))->toThrow(QueryException::class);
    });
});

describe('store average', function () {
    it('shows the average and the count in the catalogue', function () {
        $store = Store::factory()->create();
        foreach ([5, 4, 4] as $stars) {
            $order = Order::factory()->create(['store_id' => $store->id, 'status' => OrderStatus::Completed, 'completed_at' => now()]);
            Rating::query()->create(['order_id' => $order->id, 'user_id' => $order->user_id, 'store_id' => $store->id, 'store_rating' => $stars, 'created_at' => now()]);
        }

        $this->getJson("/api/v1/stores/{$store->id}")->assertOk()->assertJsonPath('data.rating_average', 4.3)->assertJsonPath('data.rating_count', 3);
        $listed = collect($this->getJson('/api/v1/stores')->assertOk()->json('data'))->firstWhere('id', $store->id);
        expect($listed['rating_count'])->toBe(3)->and($listed['rating_average'])->toBe(4.3);
    });

    it('says null while nobody rated', function () {
        $store = Store::factory()->create();

        $this->getJson("/api/v1/stores/{$store->id}")->assertOk()->assertJsonPath('data.rating_average', null)->assertJsonPath('data.rating_count', 0);
    });
});

describe('moderation', function () {
    it('hides a comment, keeps the rating counted and audits it', function () {
        $order = deliveredOrder();
        $rating = Rating::query()->create(['order_id' => $order->id, 'user_id' => $order->user_id, 'store_id' => $order->store_id, 'store_rating' => 1, 'comment' => 'Texto ofensivo', 'created_at' => now()]);
        $operator = User::factory()->create()->assignRole(RoleName::Operador->value);

        Sanctum::actingAs($operator);
        $this->postJson("/api/v1/admin/ratings/{$rating->id}/hide-comment", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/ratings/{$rating->id}/hide-comment", ['reason' => 'Linguagem ofensiva'])
            ->assertOk()->assertJsonPath('data.comment_hidden', true);

        expect(AuditLog::query()->where('action', 'rating.comment_hidden')->where('actor_id', $operator->id)->exists())->toBeTrue()
            ->and(Rating::query()->count())->toBe(1);

        $this->getJson('/api/v1/admin/ratings?with_comment=1')->assertOk()->assertJsonCount(1, 'data');
    });

    it('is only for the team', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/ratings')->assertForbidden();
        $this->postJson('/api/v1/admin/ratings/1/hide-comment', ['reason' => 'abc'])->assertForbidden();
    });
});
