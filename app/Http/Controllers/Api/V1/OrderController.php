<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Orders\OrderPlacementService;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/orders — confirmar um pedido com uma cotação válida.
 *
 * Exige o cabeçalho Idempotency-Key. Repetir o mesmo pedido devolve o pedido
 * já criado (200 com Idempotent-Replayed: true) em vez de criar outro.
 */
class OrderController extends Controller
{
    public function store(PlaceOrderRequest $request, OrderPlacementService $orders): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $key = $request->idempotencyKey();
        $method = PaymentMethod::from($request->validated('payment_method'));

        // O pagamento electrónico chega com o fornecedor escolhido (Fase 5).
        if ($method !== PaymentMethod::Cash) {
            throw new ApiException('payment_method_unavailable', 'Este método de pagamento ainda não está disponível.', 422);
        }

        $placed = $orders->place($user, $key, (string) $request->validated('quote_id'), $method, $request->validated('notes'));

        $order = $placed->order->load(['store', 'items', 'history']);
        $data = (new OrderResource($order))->resolve($request);

        return $placed->replayed
            ? ApiResponse::success($data, headers: ['Idempotent-Replayed' => 'true'])
            : ApiResponse::created($data);
    }
}
