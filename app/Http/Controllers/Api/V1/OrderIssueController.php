<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /orders/{order}/issues — o cliente pede ajuda sobre um pedido seu.
 * As notas internas da equipa nunca aparecem aqui.
 */
class OrderIssueController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request, int $order): JsonResponse
    {
        $found = $this->ownOrder($request, $order);

        $list = SupportTicket::query()->where('order_id', $found->id)->latest('id')->get();

        return ApiResponse::success($list->map(fn (SupportTicket $t): array => $this->present($t))->all());
    }

    public function store(Request $request, int $order): JsonResponse
    {
        $found = $this->ownOrder($request, $order);

        $data = $request->validate([
            'category' => ['required', Rule::in(TicketCategory::values())],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $ticket = $this->tickets->open($user, $found, TicketCategory::from($data['category']), $data['description']);

        return ApiResponse::created($this->present($ticket));
    }

    private function ownOrder(Request $request, int $order): Order
    {
        /** @var User $user */
        $user = $request->user();

        return Order::query()->where('user_id', $user->id)->findOrFail($order);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SupportTicket $t): array
    {
        return [
            'id' => $t->id,
            'order_id' => $t->order_id,
            'category' => $t->category->value,
            'description' => $t->description,
            'status' => $t->status->value,
            'resolution' => $t->resolution,
            'created_at' => $t->created_at->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
        ];
    }
}
