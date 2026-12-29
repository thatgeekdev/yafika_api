<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Http\Responses\ApiResponse;
use App\Models\DeliveryOffer;
use App\Services\Delivery\OfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /courier/offers e POST /courier/offers/{id}/accept|decline.
 */
class OfferController extends CourierController
{
    public function __construct(private readonly OfferService $offers) {}

    public function index(Request $request): JsonResponse
    {
        $courier = $this->courier($request);

        return ApiResponse::success(
            $this->offers->pendingFor($courier)->map(fn (DeliveryOffer $o): array => $this->resource($o))->all(),
        );
    }

    public function accept(Request $request, int $offer): JsonResponse
    {
        $result = $this->offers->accept($this->courier($request), $offer);

        return ApiResponse::success(['id' => $result->id, 'status' => $result->status->value, 'delivery_id' => $result->delivery_id]);
    }

    public function decline(Request $request, int $offer): JsonResponse
    {
        $result = $this->offers->decline($this->courier($request), $offer);

        return ApiResponse::success(['id' => $result->id, 'status' => $result->status->value]);
    }

    /**
     * O entregador vê onde levantar, o bairro de destino e quanto ganha; a morada exacta e o
     * telefone do cliente só aparecem depois de aceitar.
     *
     * @return array<string, mixed>
     */
    private function resource(DeliveryOffer $offer): array
    {
        $order = $offer->delivery->order;

        return [
            'id' => $offer->id,
            'delivery_id' => $offer->delivery_id,
            'expires_at' => $offer->expires_at->toIso8601String(),
            'store' => [
                'name' => $order->store->name,
                'address' => $order->store->address_line,
                'latitude' => $order->store->latitude,
                'longitude' => $order->store->longitude,
            ],
            'destination_neighborhood' => $order->destination_neighborhood,
            'distance_m' => $order->distance_m,
            'courier_amount_minor' => $order->courier_amount_minor,
            'currency' => $order->currency,
            'payment_method' => $order->payment_method->value,
            'collect_cash_minor' => match ($order->payment_method->value) {
                'cash' => $order->total_minor,
                'direct' => $order->delivery_fee_minor,
                default => 0,
            },
            // Pagamento directo: os produtos já foram pagos à loja; só se cobra a entrega.
            'collect_scope' => $order->payment_method->value === 'direct' ? 'delivery_only' : ($order->payment_method->value === 'cash' ? 'total' : 'none'),
        ];
    }
}
