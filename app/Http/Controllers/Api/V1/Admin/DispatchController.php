<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OfferDeliveryRequest;
use App\Http\Responses\ApiResponse;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\DeliveryCompletionService;
use App\Services\Delivery\DispatchService;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consola do operador (como API): entregas por atribuir, entregadores online e envio de ofertas.
 * Exige a permissão deliveries.dispatch.
 */
class DispatchController extends Controller
{
    public function deliveries(): JsonResponse
    {
        $deliveries = Delivery::query()
            ->with('order.store')
            ->whereIn('status', [DeliveryStatus::Unassigned->value, DeliveryStatus::Offered->value])
            ->oldest('created_at')
            ->limit(100)
            ->get();

        return ApiResponse::success($deliveries->map(fn (Delivery $d): array => $this->deliveryResource($d))->all());
    }

    public function couriers(Request $request): JsonResponse
    {
        $request->validate(['delivery_id' => ['sometimes', 'integer', 'exists:deliveries,id']]);

        $store = null;
        if ($request->filled('delivery_id')) {
            $store = Delivery::query()->with('order.store')->findOrFail($request->integer('delivery_id'))->order->store;
        }

        $busy = Delivery::query()->whereIn('status', DeliveryStatus::activeValues())->pluck('courier_id')->all();
        $offered = DeliveryOffer::query()
            ->where('status', OfferStatus::Pending->value)->where('expires_at', '>', now())->pluck('courier_id')->all();

        $rows = CourierPresence::query()->where('is_online', true)->with('user')->get()
            ->map(function (CourierPresence $p) use ($store, $busy, $offered): array {
                $distance = null;
                if ($store !== null && $store->latitude !== null && $p->latitude !== null) {
                    $distance = Geo::distanceMeters((float) $p->latitude, (float) $p->longitude, (float) $store->latitude, (float) $store->longitude);
                }

                return [
                    'courier_id' => $p->user_id,
                    'name' => $p->user->name,
                    'free' => ! in_array($p->user_id, $busy, true) && ! in_array($p->user_id, $offered, true),
                    'latitude' => $p->latitude,
                    'longitude' => $p->longitude,
                    'located_at' => $p->located_at?->toIso8601String(),
                    'distance_to_store_m' => $distance,
                ];
            })
            ->sortBy(fn (array $r): int => $r['distance_to_store_m'] ?? PHP_INT_MAX)
            ->values()
            ->all();

        return ApiResponse::success($rows);
    }

    public function unlockCode(Request $request, int $delivery, DeliveryCompletionService $completion): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();

        $unlocked = $completion->unlockCode($operator, Delivery::query()->findOrFail($delivery));

        return ApiResponse::success(['id' => $unlocked->id, 'code_locked' => false]);
    }

    public function offer(OfferDeliveryRequest $request, int $delivery, DispatchService $dispatch): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $found = Delivery::query()->findOrFail($delivery);
        $courier = User::query()->findOrFail((int) $request->validated('courier_id'));

        $offer = $dispatch->offer($operator, $found, $courier);

        return ApiResponse::created([
            'id' => $offer->id,
            'delivery_id' => $offer->delivery_id,
            'courier_id' => $offer->courier_id,
            'status' => $offer->status->value,
            'expires_at' => $offer->expires_at->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryResource(Delivery $d): array
    {
        /** @var Order $order */
        $order = $d->order;

        return [
            'id' => $d->id,
            'status' => $d->status->value,
            'order_id' => $order->id,
            'order_number' => $order->number,
            'store' => ['id' => $order->store->id, 'name' => $order->store->name, 'address' => $order->store->address_line],
            'destination' => [
                'neighborhood' => $order->destination_neighborhood,
                'reference_point' => $order->destination_reference_point,
                'latitude' => $order->destination_latitude,
                'longitude' => $order->destination_longitude,
            ],
            'courier_amount_minor' => $order->courier_amount_minor,
            'currency' => $order->currency,
            'payment_method' => $order->payment_method->value,
            'waiting_minutes' => (int) $d->created_at->diffInMinutes(now(), true),
            'created_at' => $d->created_at->toIso8601String(),
        ];
    }
}
