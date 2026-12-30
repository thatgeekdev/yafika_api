<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;

/**
 * GET /orders/{order}/delivery — o cliente acompanha a entrega do seu pedido.
 *
 * O código de entrega, o contacto e a posição do entregador só existem
 * enquanto a entrega está em curso.
 */
class OrderDeliveryController extends Controller
{
    public function show(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $found = Order::query()->findOrFail($order);

        if (Gate::forUser($user)->denies('view', $found)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$order]);
        }

        $delivery = Delivery::query()->with('courier.courierProfile')->where('order_id', $found->id)->latest('id')->first();

        if ($delivery === null) {
            throw new ApiException('delivery_not_found', 'Este pedido ainda não tem entrega.', 404);
        }

        $active = $delivery->status->isActiveForCourier();
        $courier = $delivery->courier;

        return ApiResponse::success([
            'id' => $delivery->id,
            'status' => $delivery->status->value,
            'courier' => $courier === null || ! $active ? null : [
                'name' => $courier->name,
                'avatar_url' => MediaUrl::public($courier->avatar_path),
                'phone' => $courier->phone,
                'vehicle' => $courier->courierProfile?->vehicle_type->value,
                'plate' => $courier->courierProfile?->plate,
                'position' => $this->position($courier),
            ],
            // O cliente diz o código ao entregador à porta; depois de entregue já não serve.
            'code' => $active && $delivery->code_encrypted !== null ? Crypt::decryptString($delivery->code_encrypted) : null,
            'picked_up_at' => $delivery->picked_up_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
            'failure_reason' => $delivery->failure_reason?->value,
        ]);
    }

    /**
     * @return array{latitude: float, longitude: float, located_at: string}|null
     */
    private function position(User $courier): ?array
    {
        $presence = CourierPresence::query()->find($courier->id);

        if ($presence === null || $presence->latitude === null || $presence->located_at === null) {
            return null;
        }

        // Uma posição velha enganava o cliente.
        if ($presence->located_at->lt(now()->subMinutes((int) config('delivery.location_fresh_minutes')))) {
            return null;
        }

        return [
            'latitude' => (float) $presence->latitude,
            'longitude' => (float) $presence->longitude,
            'located_at' => $presence->located_at->toIso8601String(),
        ];
    }
}
