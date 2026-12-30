<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderStatus;
use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Services\Admin\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Monitor de pedidos para a equipa (permissão orders.monitor): todos os pedidos
 * activos, com filtros, e os atrasados em destaque.
 */
class OrderMonitorController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'array', 'max:8'],
            'status.*' => ['string', Rule::in(OrderStatus::values())],
            'late' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $lateAfter = $this->settings->int(SettingKey::LateAfterMinutes);

        $query = Order::query()
            ->with(['store', 'delivery'])
            ->withMax('history as last_change_at', 'created_at')
            ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value, OrderStatus::Rejected->value]);

        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        if (isset($filters['status'])) {
            $query->whereIn('status', $filters['status']);
        }

        if ($request->boolean('late')) {
            // Sem prazo definido nada é atrasado: o filtro devolve vazio em vez de tudo.
            $lateAfter === null ? $query->whereRaw('1 = 0') : $this->onlyLate($query, $lateAfter);
        }

        $paginator = $query
            ->orderBy('placed_at')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 50), page: (int) ($filters['page'] ?? 1));

        $now = now();

        $rows = $paginator->getCollection()->map(function (Order $order) use ($lateAfter, $now): array {
            $lastChange = $order->getAttribute('last_change_at');
            $since = is_string($lastChange) ? CarbonImmutable::parse($lastChange) : $order->placed_at;
            $minutes = (int) $since->diffInMinutes($now, true);

            return [
                'id' => $order->id,
                'number' => $order->number,
                'store' => ['id' => $order->store->id, 'name' => $order->store->name],
                'status' => $order->status->value,
                'payment_status' => $order->payment_status->value,
                'payment_method' => $order->payment_method->value,
                'delivery_status' => $order->delivery?->status->value,
                'total_minor' => $order->total_minor,
                'currency' => $order->currency,
                'placed_at' => $order->placed_at->toIso8601String(),
                'minutes_in_status' => $minutes,
                'is_late' => $lateAfter !== null && $minutes > $lateAfter,
            ];
        })->all();

        return ApiResponse::success($rows, [
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'late_after_minutes' => $lateAfter,
        ]);
    }

    public function show(int $order): JsonResponse
    {
        $found = Order::query()
            ->with(['store', 'customer', 'items', 'history', 'delivery.courier', 'payments'])
            ->findOrFail($order);

        $delivery = $found->delivery;

        return ApiResponse::success([
            'id' => $found->id,
            'number' => $found->number,
            'store' => ['id' => $found->store->id, 'name' => $found->store->name],
            'customer' => ['id' => $found->customer->id, 'name' => $found->customer->name, 'phone' => $found->customer->phone],
            // Os três estados, cada um com o seu valor.
            'states' => [
                'order' => $found->status->value,
                'payment' => $found->payment_status->value,
                'delivery' => $delivery?->status->value,
            ],
            'totals' => [
                'items_subtotal_minor' => $found->items_subtotal_minor,
                'delivery_fee_minor' => $found->delivery_fee_minor,
                'total_minor' => $found->total_minor,
                'courier_amount_minor' => $found->courier_amount_minor,
                'commission_minor' => $found->commission_minor,
                'currency' => $found->currency,
            ],
            'items' => $found->items->map(fn ($i): array => [
                'name' => $i->name,
                'quantity' => $i->quantity,
                'line_total_minor' => $i->line_total_minor,
            ])->all(),
            'delivery' => $delivery === null ? null : [
                'id' => $delivery->id,
                'status' => $delivery->status->value,
                'courier' => $delivery->courier === null ? null : ['id' => $delivery->courier->id, 'name' => $delivery->courier->name],
                'code_locked' => $delivery->code_locked_at !== null,
                'code_attempts' => $delivery->code_attempts,
                'failure_reason' => $delivery->failure_reason?->value,
                'failure_note' => $delivery->failure_note,
            ],
            'payments' => $found->payments->map(fn ($p): array => [
                'id' => $p->id,
                'method' => $p->method->value,
                'status' => $p->status->value,
                'amount_minor' => $p->amount_minor,
            ])->all(),
            'history' => $found->history->map(fn ($h): array => [
                'from' => $h->from_status?->value,
                'to' => $h->to_status->value,
                'by' => $h->actor_type,
                'reason' => $h->reason,
                'at' => $h->created_at->toIso8601String(),
            ])->all(),
            'placed_at' => $found->placed_at->toIso8601String(),
        ]);
    }

    /**
     * @param  Builder<Order>  $query
     */
    private function onlyLate(Builder $query, int $minutes): void
    {
        $limit = now()->subMinutes($minutes);

        // Parado há mais de $minutes: a última mudança de estado (ou o pedido, se nunca mudou) é anterior ao limite.
        $query->whereRaw('COALESCE((SELECT MAX(created_at) FROM order_status_history h WHERE h.order_id = orders.id), orders.placed_at) < ?', [$limit]);
    }
}
