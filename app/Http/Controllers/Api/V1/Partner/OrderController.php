<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PartnerOrderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * /api/v1/partner/orders — a fila de pedidos das lojas de que a conta é membro.
 *
 * Pedidos de outras lojas respondem 404. Um parceiro suspenso continua a ver
 * os pedidos mas não pode agir sobre eles.
 */
class OrderController extends Controller
{
    private const EAGER = ['customer', 'items', 'history'];

    public function __construct(private readonly OrderTransitionService $transitions) {}

    /**
     * GET /partner/orders?store_id=&status[]=&page=&per_page=
     *
     * Por omissão, os pedidos em curso, os mais antigos primeiro (a fila).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'array', 'max:8'],
            'status.*' => ['string', Rule::in(OrderStatus::values())],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Order::query()->managedBy($this->user($request))->with(self::EAGER);

        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        $statuses = $filters['status'] ?? [
            OrderStatus::PendingPartner->value, OrderStatus::Accepted->value,
            OrderStatus::Preparing->value, OrderStatus::ReadyForPickup->value,
        ];

        $paginator = $query
            ->whereIn('status', $statuses)
            ->orderBy('placed_at')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));

        return ApiResponse::success(
            PartnerOrderResource::collection($paginator->getCollection())->resolve($request),
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                // Quantos esperam resposta da loja (para o alerta).
                'pending_count' => Order::query()->managedBy($this->user($request))->where('status', OrderStatus::PendingPartner->value)->count(),
            ],
        );
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $found = $this->find($request, $order)->load(self::EAGER);

        return ApiResponse::success((new PartnerOrderResource($found))->resolve($request));
    }

    public function accept(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'estimated_prep_minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ]);

        return $this->move($request, $order, OrderStatus::Accepted, null, ['estimated_prep_minutes' => $data['estimated_prep_minutes']]);
    }

    public function reject(Request $request, int $order): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        return $this->move($request, $order, OrderStatus::Rejected, $data['reason']);
    }

    public function preparing(Request $request, int $order): JsonResponse
    {
        return $this->move($request, $order, OrderStatus::Preparing);
    }

    public function ready(Request $request, int $order): JsonResponse
    {
        return $this->move($request, $order, OrderStatus::ReadyForPickup);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function move(Request $request, int $id, OrderStatus $to, ?string $reason = null, array $attributes = []): JsonResponse
    {
        $user = $this->user($request);
        $order = $this->find($request, $id);

        Gate::forUser($user)->authorize('partnerAct', $order);

        $updated = $this->transitions->transition($order, $to, OrderActor::Partner, $user, $reason, $attributes);

        return ApiResponse::success((new PartnerOrderResource($updated->load(self::EAGER)))->resolve($request));
    }

    private function find(Request $request, int $id): Order
    {
        $order = Order::query()->managedBy($this->user($request))->find($id);

        if ($order === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
        }

        return $order;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
