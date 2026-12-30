<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\User;
use App\Services\DirectPayments\DirectPaymentService;
use App\Services\Orders\OrderPlacementService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * /api/v1/orders — pedidos do cliente autenticado.
 *
 * POST confirma um pedido com uma cotação válida.
 * Exige o cabeçalho Idempotency-Key. Repetir o mesmo pedido devolve o pedido
 * já criado (200 com Idempotent-Replayed: true) em vez de criar outro.
 */
class OrderController extends Controller
{
    public function store(PlaceOrderRequest $request, OrderPlacementService $orders, PaymentGatewayManager $gateways): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $key = $request->idempotencyKey();
        $method = PaymentMethod::from($request->validated('payment_method'));

        // Um método sem fornecedor configurado está indisponível (o M-Pesa real ainda não foi escolhido).
        if ($method !== PaymentMethod::Direct && ! $gateways->supports($method)) {
            throw new ApiException('payment_method_unavailable', 'Este método de pagamento ainda não está disponível.', 422);
        }

        $placed = $orders->place($user, $key, (string) $request->validated('quote_id'), $method, $request->validated('notes'));

        $order = $placed->order->load(['store', 'items', 'history', 'latestPayment', 'paymentParts.receipt']);
        $data = (new OrderResource($order))->resolve($request);

        return $placed->replayed
            ? ApiResponse::success($data, headers: ['Idempotent-Replayed' => 'true'])
            : ApiResponse::created($data);
    }

    /**
     * GET /orders?active=1&page=1&per_page=20 — os pedidos do cliente, os mais recentes primeiro.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $request->validate([
            'active' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Order::query()
            ->where('user_id', $user->id)
            ->with('store')
            ->orderByDesc('id');

        if (array_key_exists('active', $filters)) {
            $terminal = [OrderStatus::Rejected->value, OrderStatus::Completed->value, OrderStatus::Cancelled->value];
            $request->boolean('active')
                ? $query->whereNotIn('status', $terminal)
                : $query->whereIn('status', $terminal);
        }

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));

        return ApiResponse::success(
            OrderResource::collection($paginator->getCollection())->resolve($request),
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $found = $this->ownOrder($request, $order)->load(['store', 'items', 'history', 'latestPayment', 'paymentParts.receipt']);

        return ApiResponse::success((new OrderResource($found))->resolve($request));
    }

    /**
     * POST /orders/{id}/cancel — só antes de a loja aceitar (D-005), com motivo.
     */
    public function cancel(CancelOrderRequest $request, int $order, OrderTransitionService $transitions, DirectPaymentService $direct): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $found = $this->ownOrder($request, $order);

        $direct->assertCustomerCanCancel($found);

        $cancelled = $transitions->transition($found, OrderStatus::Cancelled, OrderActor::Customer, $user, $request->validated('reason'));

        return ApiResponse::success((new OrderResource($cancelled->load(['store', 'items', 'history', 'latestPayment', 'paymentParts.receipt'])))->resolve($request));
    }

    /**
     * O pedido de outra pessoa responde 404, como se não existisse.
     */
    private function ownOrder(Request $request, int $id): Order
    {
        /** @var User $user */
        $user = $request->user();

        $order = Order::query()->findOrFail($id);

        if (Gate::forUser($user)->denies('view', $order)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
        }

        return $order;
    }
}
