<?php

namespace App\Http\Controllers\Api\V1\Courier;

use App\Http\Responses\ApiResponse;
use App\Models\Delivery;
use App\Services\Delivery\CourierProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entrega em curso do entregador. O código de entrega nunca sai daqui: quem o diz é o cliente.
 */
class DeliveryController extends CourierController
{
    public function __construct(private readonly CourierProgressService $progress) {}

    public function active(Request $request): JsonResponse
    {
        $delivery = $this->progress->active($this->courier($request));

        return ApiResponse::success($delivery === null ? null : $this->resource($delivery));
    }

    public function arrivedStore(Request $request, int $delivery): JsonResponse
    {
        return $this->respond($this->progress->arrivedAtStore($this->courier($request), $delivery));
    }

    public function pickedUp(Request $request, int $delivery): JsonResponse
    {
        return $this->respond($this->progress->pickedUp($this->courier($request), $delivery));
    }

    public function arrivedDestination(Request $request, int $delivery): JsonResponse
    {
        return $this->respond($this->progress->arrivedAtDestination($this->courier($request), $delivery));
    }

    private function respond(Delivery $delivery): JsonResponse
    {
        return ApiResponse::success($this->resource($delivery->load(['order.store', 'order.customer'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(Delivery $delivery): array
    {
        $order = $delivery->order;
        $store = $order->store;
        $active = $delivery->status->isActiveForCourier();

        return [
            'id' => $delivery->id,
            'status' => $delivery->status->value,
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status->value,
                'ready' => $order->status->value === 'ready_for_pickup',
            ],
            'store' => [
                'name' => $store->name,
                'address' => $store->address_line,
                'latitude' => $store->latitude,
                'longitude' => $store->longitude,
            ],
            'destination' => [
                'neighborhood' => $order->destination_neighborhood,
                'reference_point' => $order->destination_reference_point,
                'instructions' => $order->destination_instructions,
                'latitude' => $order->destination_latitude,
                'longitude' => $order->destination_longitude,
            ],
            // O contacto do cliente só existe enquanto a entrega está activa.
            'customer' => $active ? ['name' => $order->customer->name, 'phone' => $order->customer->phone] : null,
            'courier_amount_minor' => $order->courier_amount_minor,
            'collect_cash_minor' => $order->payment_method->value === 'cash' ? $order->total_minor : 0,
            'currency' => $order->currency,
            'assigned_at' => $delivery->assigned_at?->toIso8601String(),
            'picked_up_at' => $delivery->picked_up_at?->toIso8601String(),
        ];
    }
}
