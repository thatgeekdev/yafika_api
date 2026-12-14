<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InitiatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\PaymentInitiationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * POST /api/v1/orders/{order}/payments — inicia o pagamento electrónico.
 * Exige Idempotency-Key. O pedido de outro cliente responde 404.
 */
class PaymentController extends Controller
{
    public function store(InitiatePaymentRequest $request, int $order, PaymentInitiationService $payments): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $key = $request->idempotencyKey();

        $found = Order::query()->findOrFail($order);

        if (Gate::forUser($user)->denies('view', $found)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$order]);
        }

        $result = $payments->initiate($user, $found, $key, $request->validated('phone'));

        $data = (new PaymentResource($result['payment']))->resolve($request);

        return $result['replayed']
            ? ApiResponse::success($data, headers: ['Idempotent-Replayed' => 'true'])
            : ApiResponse::created($data);
    }
}
