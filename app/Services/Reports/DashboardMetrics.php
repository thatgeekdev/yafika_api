<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\Product;
use App\Services\Commissions\CommissionReceivableService;
use App\Services\Delivery\CashControlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Números dos dashboards (administrador, parceiro e loja). Tudo se calcula em SQL, por
 * período (dias de Maputo, pela hora em que o pedido foi feito).
 *
 * Em todos os métodos, $storeIds limita às lojas dadas: nulo é a plataforma toda
 * (só o administrador), uma lista vazia não devolve nada. O dinheiro é sempre em
 * centavos inteiros; as variações vêm em pontos-base (1 250 = 12,5 %), sem decimais.
 */
class DashboardMetrics
{
    private const DAY = "(orders.placed_at AT TIME ZONE 'Africa/Maputo')::date";

    /** Uma entrega por atribuir há mais de tantos minutos conta como atrasada. */
    public const LATE_MINUTES = 10;

    /** Segundos que um cálculo pesado fica guardado, para o painel não pesar na base de dados. */
    private const CACHE_SECONDS = 60;

    /**
     * @param  list<int>|null  $storeIds
     * @return array<string, int|null>
     */
    public function kpis(Period $period, ?array $storeIds): array
    {
        return $this->remember('kpis', $period, $storeIds, function () use ($period, $storeIds): array {
            $row = $this->orders($period, $storeIds)->toBase()
                ->selectRaw('COUNT(*) AS orders')
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status = 'completed') AS completed")
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status = 'rejected') AS rejected")
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status = 'cancelled') AS cancelled")
                ->selectRaw("COALESCE(SUM(orders.items_subtotal_minor) FILTER (WHERE orders.status = 'completed'), 0) AS sales_minor")
                ->selectRaw("COALESCE(SUM(COALESCE(orders.commission_minor, 0) + orders.delivery_fee_minor - orders.courier_amount_minor) FILTER (WHERE orders.status = 'completed'), 0) AS revenue_minor")
                ->selectRaw("COALESCE(SUM(COALESCE(orders.commission_minor, 0)) FILTER (WHERE orders.status = 'completed'), 0) AS commission_minor")
                ->selectRaw('AVG(EXTRACT(EPOCH FROM (orders.ready_at - orders.accepted_at))) FILTER (WHERE orders.ready_at IS NOT NULL AND orders.accepted_at IS NOT NULL) AS prep_secs')
                ->first();

            $completed = (int) $row->completed;
            $closed = $completed + (int) $row->rejected + (int) $row->cancelled;

            $deliverySecs = $this->orders($period, $storeIds)
                ->join('deliveries AS d', 'd.order_id', '=', 'orders.id')
                ->where('d.status', 'delivered')
                ->toBase()
                ->selectRaw('AVG(EXTRACT(EPOCH FROM (d.delivered_at - orders.placed_at))) AS secs')
                ->value('secs');

            $rating = DB::table('ratings')
                ->where('created_at', '>=', $period->start())
                ->where('created_at', '<', $period->end())
                ->when($storeIds !== null, fn ($q) => $q->whereIn('store_id', $storeIds))
                ->selectRaw('COUNT(*) AS total, ROUND(AVG(store_rating) * 100) AS avg_x100')
                ->first();

            return [
                'orders' => (int) $row->orders,
                'completed' => $completed,
                'rejected' => (int) $row->rejected,
                'cancelled' => (int) $row->cancelled,
                'sales_minor' => (int) $row->sales_minor,
                'revenue_minor' => (int) $row->revenue_minor,
                'commission_minor' => (int) $row->commission_minor,
                'avg_ticket_minor' => $completed > 0 ? intdiv((int) $row->sales_minor, $completed) : 0,
                'cancellation_bps' => $closed > 0 ? intdiv(((int) $row->rejected + (int) $row->cancelled) * 10000, $closed) : 0,
                'avg_prep_minutes' => $row->prep_secs !== null ? (int) round(((float) $row->prep_secs) / 60) : null,
                'avg_delivery_minutes' => $deliverySecs !== null ? (int) round(((float) $deliverySecs) / 60) : null,
                'rating_x100' => $rating !== null && (int) $rating->total > 0 ? (int) $rating->avg_x100 : null,
                'rating_count' => (int) ($rating->total ?? 0),
                'new_customers' => $this->newCustomers($period, $storeIds),
            ];
        });
    }

    /**
     * Variação em pontos-base entre o período actual e o anterior; nulo se antes era zero.
     */
    public function change(int|float|null $current, int|float|null $previous): ?int
    {
        if ($current === null || $previous === null || (float) $previous === 0.0) {
            return null;
        }

        return (int) round((((float) $current - (float) $previous) * 10000) / (float) $previous);
    }

    /**
     * Pedidos e vendas por dia, com os dias sem pedidos a zero.
     *
     * @param  list<int>|null  $storeIds
     * @return array{dates: list<string>, labels: list<string>, orders: list<int>, completed: list<int>, sales_minor: list<int>, new_customers: list<int>}
     */
    public function daily(Period $period, ?array $storeIds): array
    {
        return $this->remember('daily', $period, $storeIds, function () use ($period, $storeIds): array {
            $rows = $this->orders($period, $storeIds)->toBase()
                ->selectRaw(self::DAY.' AS day')
                ->selectRaw('COUNT(*) AS orders')
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status = 'completed') AS completed")
                ->selectRaw("COALESCE(SUM(orders.items_subtotal_minor) FILTER (WHERE orders.status = 'completed'), 0) AS sales_minor")
                ->groupByRaw(self::DAY)
                ->get()
                ->keyBy(fn (object $r): string => (string) $r->day);

            $firsts = $this->firstOrderDays($period, $storeIds);

            $out = ['dates' => [], 'labels' => [], 'orders' => [], 'completed' => [], 'sales_minor' => [], 'new_customers' => []];

            foreach ($period->days() as $day) {
                $r = $rows->get($day);
                $out['dates'][] = $day;
                $out['labels'][] = substr($day, 8, 2).'/'.substr($day, 5, 2);
                $out['orders'][] = (int) ($r->orders ?? 0);
                $out['completed'][] = (int) ($r->completed ?? 0);
                $out['sales_minor'][] = (int) ($r->sales_minor ?? 0);
                $out['new_customers'][] = (int) ($firsts[$day] ?? 0);
            }

            return $out;
        });
    }

    /**
     * Pedidos por hora do dia (0 a 23, hora de Maputo): as horas de maior movimento.
     *
     * @param  list<int>|null  $storeIds
     * @return list<int> 24 valores
     */
    public function byHour(Period $period, ?array $storeIds): array
    {
        return $this->remember('hour', $period, $storeIds, function () use ($period, $storeIds): array {
            $rows = $this->orders($period, $storeIds)->toBase()
                ->selectRaw("EXTRACT(HOUR FROM orders.placed_at AT TIME ZONE 'Africa/Maputo')::int AS h")
                ->selectRaw('COUNT(*) AS total')
                ->groupByRaw('1')
                ->pluck('total', 'h');

            return array_map(fn (int $h): int => (int) ($rows[$h] ?? 0), range(0, 23));
        });
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return array<string, int> estado => pedidos
     */
    public function byStatus(Period $period, ?array $storeIds): array
    {
        return $this->remember('status', $period, $storeIds, fn (): array => $this->orders($period, $storeIds)->toBase()
            ->selectRaw('orders.status AS k, COUNT(*) AS total')->groupBy('orders.status')->orderByDesc('total')
            ->pluck('total', 'k')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return array<string, int> forma de pagamento => pedidos
     */
    public function byPayment(Period $period, ?array $storeIds): array
    {
        return $this->remember('payment', $period, $storeIds, fn (): array => $this->orders($period, $storeIds)->toBase()
            ->selectRaw('orders.payment_method AS k, COUNT(*) AS total')->groupBy('orders.payment_method')->orderByDesc('total')
            ->pluck('total', 'k')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * Para onde vai o dinheiro dos pedidos concluídos, por forma de pagamento:
     * produtos (da loja), entregas (do entregador e da Yafika) e comissão.
     *
     * @param  list<int>|null  $storeIds
     * @return list<array{method: string, orders: int, products_minor: int, delivery_minor: int, total_minor: int, commission_minor: int, store_minor: int, courier_minor: int, platform_delivery_minor: int}>
     */
    public function moneyFlows(Period $period, ?array $storeIds): array
    {
        return $this->remember('money_flows', $period, $storeIds, function () use ($period, $storeIds): array {
            return $this->orders($period, $storeIds)->where('orders.status', 'completed')->toBase()
                ->selectRaw('orders.payment_method AS method, COUNT(*) AS orders')
                ->selectRaw('COALESCE(SUM(orders.items_subtotal_minor), 0) AS products_minor')
                ->selectRaw('COALESCE(SUM(orders.delivery_fee_minor), 0) AS delivery_minor')
                ->selectRaw('COALESCE(SUM(orders.total_minor), 0) AS total_minor')
                ->selectRaw('COALESCE(SUM(orders.commission_minor), 0) AS commission_minor')
                ->selectRaw('COALESCE(SUM(orders.store_amount_minor), 0) AS store_minor')
                ->selectRaw('COALESCE(SUM(orders.courier_amount_minor), 0) AS courier_minor')
                ->selectRaw('COALESCE(SUM(orders.delivery_fee_minor - orders.courier_amount_minor), 0) AS platform_delivery_minor')
                ->groupBy('orders.payment_method')
                ->orderByDesc('total_minor')
                ->get()
                ->map(fn (object $r): array => [
                    'method' => (string) $r->method,
                    'orders' => (int) $r->orders,
                    'products_minor' => (int) $r->products_minor,
                    'delivery_minor' => (int) $r->delivery_minor,
                    'total_minor' => (int) $r->total_minor,
                    'commission_minor' => (int) $r->commission_minor,
                    'store_minor' => (int) $r->store_minor,
                    'courier_minor' => (int) $r->courier_minor,
                    'platform_delivery_minor' => (int) $r->platform_delivery_minor,
                ])
                ->all();
        });
    }

    /**
     * As lojas que mais vendem no período.
     *
     * @param  list<int>|null  $storeIds
     * @return list<array<string, int|string|null>>
     */
    public function topStores(Period $period, ?array $storeIds, int $limit = 10): array
    {
        return $this->remember('top-stores-'.$limit, $period, $storeIds, function () use ($period, $storeIds, $limit): array {
            $rows = $this->orders($period, $storeIds)->toBase()
                ->join('stores', 'stores.id', '=', 'orders.store_id')
                ->selectRaw('stores.id AS store_id, stores.name AS name')
                ->selectRaw('COUNT(*) AS orders')
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status = 'completed') AS completed")
                ->selectRaw("COUNT(*) FILTER (WHERE orders.status IN ('rejected', 'cancelled')) AS lost")
                ->selectRaw("COALESCE(SUM(orders.items_subtotal_minor) FILTER (WHERE orders.status = 'completed'), 0) AS sales_minor")
                ->selectRaw('(SELECT ROUND(AVG(r.store_rating) * 100) FROM ratings r WHERE r.store_id = stores.id AND r.created_at >= ? AND r.created_at < ?) AS rating_x100', [$period->start(), $period->end()])
                ->groupBy('stores.id', 'stores.name')
                ->orderByDesc('sales_minor')
                ->orderByDesc('orders')
                ->limit($limit)
                ->get();

            return $rows->map(function (object $r): array {
                $closed = (int) $r->completed + (int) $r->lost;

                return [
                    'store_id' => (int) $r->store_id,
                    'name' => (string) $r->name,
                    'orders' => (int) $r->orders,
                    'completed' => (int) $r->completed,
                    'sales_minor' => (int) $r->sales_minor,
                    'lost_bps' => $closed > 0 ? intdiv((int) $r->lost * 10000, $closed) : 0,
                    'rating_x100' => $r->rating_x100 !== null ? (int) $r->rating_x100 : null,
                ];
            })->all();
        });
    }

    /**
     * Bairros de onde mais se pede (todos os pedidos feitos).
     *
     * @param  list<int>|null  $storeIds
     * @return array<string, int>
     */
    public function topNeighborhoods(Period $period, ?array $storeIds, int $limit = 8): array
    {
        return $this->remember('hoods-'.$limit, $period, $storeIds, fn (): array => $this->orders($period, $storeIds)->toBase()
            ->selectRaw('orders.destination_neighborhood AS k, COUNT(*) AS total')
            ->groupBy('orders.destination_neighborhood')->orderByDesc('total')->limit($limit)
            ->pluck('total', 'k')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * Produtos mais vendidos (pedidos concluídos), pelo nome que ficou gravado em cada pedido.
     *
     * @param  list<int>|null  $storeIds
     * @return list<array{name: string, quantity: int, sales_minor: int}>
     */
    public function topProducts(Period $period, ?array $storeIds, int $limit = 10): array
    {
        return $this->remember('products-'.$limit, $period, $storeIds, fn (): array => $this->orders($period, $storeIds)
            ->where('orders.status', 'completed')
            ->join('order_items AS oi', 'oi.order_id', '=', 'orders.id')
            ->toBase()
            ->selectRaw('oi.name AS name, SUM(oi.quantity)::bigint AS quantity, SUM(oi.line_total_minor)::bigint AS sales_minor')
            ->groupBy('oi.name')->orderByDesc('quantity')->orderBy('oi.name')->limit($limit)
            ->get()
            ->map(fn (object $r): array => ['name' => (string) $r->name, 'quantity' => (int) $r->quantity, 'sales_minor' => (int) $r->sales_minor])
            ->all());
    }

    /**
     * Produtos à venda que não venderam nada no período.
     *
     * @param  list<int>  $storeIds
     * @return list<string>
     */
    public function unsoldProducts(Period $period, array $storeIds, int $limit = 10): array
    {
        return Product::query()
            ->whereIn('store_id', $storeIds)
            ->where('is_available', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_items AS oi')
                ->join('orders', 'orders.id', '=', 'oi.order_id')
                ->whereColumn('oi.product_id', 'products.id')
                ->where('orders.status', 'completed')
                ->where('orders.placed_at', '>=', $period->start())
                ->where('orders.placed_at', '<', $period->end()))
            ->orderBy('name')
            ->limit($limit)
            ->pluck('name')
            ->all();
    }

    /**
     * Entregadores com mais entregas no período (só para a equipa).
     *
     * @return list<array<string, int|string|null>>
     */
    public function topCouriers(Period $period, int $limit = 10): array
    {
        return $this->remember('couriers-'.$limit, $period, null, function () use ($period, $limit): array {
            return DB::table('deliveries AS d')
                ->join('users', 'users.id', '=', 'd.courier_id')
                ->where('d.status', 'delivered')
                ->where('d.delivered_at', '>=', $period->start())
                ->where('d.delivered_at', '<', $period->end())
                ->selectRaw('users.id AS courier_id, users.name AS name, COUNT(*) AS deliveries')
                ->selectRaw('AVG(EXTRACT(EPOCH FROM (d.delivered_at - d.assigned_at))) FILTER (WHERE d.assigned_at IS NOT NULL) AS secs')
                ->selectRaw('(SELECT ROUND(AVG(r.courier_rating) * 100) FROM ratings r WHERE r.courier_id = users.id AND r.courier_rating IS NOT NULL AND r.created_at >= ? AND r.created_at < ?) AS rating_x100', [$period->start(), $period->end()])
                ->groupBy('users.id', 'users.name')
                ->orderByDesc('deliveries')
                ->limit($limit)
                ->get()
                ->map(fn (object $r): array => [
                    'courier_id' => (int) $r->courier_id,
                    'name' => (string) $r->name,
                    'deliveries' => (int) $r->deliveries,
                    'avg_minutes' => $r->secs !== null ? (int) round(((float) $r->secs) / 60) : null,
                    'rating_x100' => $r->rating_x100 !== null ? (int) $r->rating_x100 : null,
                ])
                ->all();
        });
    }

    /**
     * O que está a acontecer agora (sem período, nunca fica em cache).
     *
     * @return array<string, int|null>
     */
    public function realtime(): array
    {
        $lateBefore = now()->subMinutes(self::LATE_MINUTES);
        $freshFrom = now()->subMinutes((int) config('delivery.location_fresh_minutes', 10));
        $cash = $this->cashHeld();

        return [
            'unassigned' => (int) DB::table('deliveries')->where('status', 'unassigned')->count(),
            'unassigned_late' => (int) DB::table('deliveries')->where('status', 'unassigned')->where('created_at', '<', $lateBefore)->count(),
            'active_orders' => (int) DB::table('orders')->whereNotIn('status', ['completed', 'rejected', 'cancelled'])->count(),
            'open_tickets' => (int) DB::table('support_tickets')->whereIn('status', ['open', 'in_progress'])->count(),
            'couriers_online' => (int) DB::table('courier_presence')->where('is_online', true)->where('located_at', '>=', $freshFrom)->count(),
            'cash_held_minor' => $cash['held_minor'],
            'cash_limit_minor' => $cash['limit_minor'],
            'couriers_over_limit' => $cash['over_limit'],
        ];
    }

    /**
     * Dinheiro que a Yafika tem a receber ou a pagar (sem período).
     *
     * @return array{commission_balance_minor: int, stores_owing: int, settlements_to_pay: int, settlements_to_pay_minor: int}
     */
    public function money(): array
    {
        $commissions = app(CommissionReceivableService::class)->totals();

        $pending = DB::table('settlement_batches AS b')
            ->join('settlement_lines AS l', 'l.batch_id', '=', 'b.id')
            ->where('b.status', 'generated')
            ->selectRaw('COUNT(DISTINCT b.id) AS batches, COALESCE(SUM(l.net_minor), 0)::bigint AS net')
            ->first();

        return [
            'commission_balance_minor' => max(0, $commissions['balance_minor']),
            'stores_owing' => $commissions['stores_owing'],
            'settlements_to_pay' => (int) ($pending->batches ?? 0),
            'settlements_to_pay_minor' => (int) ($pending->net ?? 0),
        ];
    }

    /**
     * Reclamações do período por categoria (só para a equipa).
     *
     * @return array<string, int>
     */
    public function ticketsByCategory(Period $period): array
    {
        return $this->remember('tickets', $period, null, fn (): array => DB::table('support_tickets')
            ->where('created_at', '>=', $period->start())
            ->where('created_at', '<', $period->end())
            ->selectRaw('category AS k, COUNT(*) AS total')->groupBy('category')->orderByDesc('total')
            ->pluck('total', 'k')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * O que a loja tem de fazer já: pedidos à espera de resposta e pagamentos por confirmar.
     *
     * @param  list<int>  $storeIds
     * @return array{to_accept: int, payments_to_confirm: int, preparing: int}
     */
    public function storeQueue(array $storeIds): array
    {
        return [
            'to_accept' => (int) DB::table('orders')->whereIn('store_id', $storeIds)->where('status', 'pending_partner')->count(),
            'payments_to_confirm' => (int) DB::table('payment_parts AS p')
                ->join('orders', 'orders.id', '=', 'p.order_id')
                ->whereIn('orders.store_id', $storeIds)
                ->where('p.kind', 'products')->where('p.status', 'submitted')
                ->where('orders.status', 'pending_partner')
                ->count(),
            'preparing' => (int) DB::table('orders')->whereIn('store_id', $storeIds)->whereIn('status', ['accepted', 'preparing', 'ready_for_pickup'])->count(),
        ];
    }

    /**
     * Linhas do relatório "por loja" do parceiro (todas as lojas dele lado a lado).
     *
     * @param  list<int>  $storeIds
     * @return list<array<string, int|string|null>>
     */
    public function storeComparison(Period $period, array $storeIds): array
    {
        return $this->topStores($period, $storeIds, 50);
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return Builder<Order>
     */
    private function orders(Period $period, ?array $storeIds): Builder
    {
        return Order::query()
            ->where('orders.placed_at', '>=', $period->start())
            ->where('orders.placed_at', '<', $period->end())
            ->when($storeIds !== null, fn (Builder $q) => $q->whereIn('orders.store_id', $storeIds));
    }

    /**
     * Clientes cujo primeiro pedido (nestas lojas) caiu no período.
     *
     * @param  list<int>|null  $storeIds
     */
    private function newCustomers(Period $period, ?array $storeIds): int
    {
        return array_sum($this->firstOrderDays($period, $storeIds));
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return array<string, int> dia => clientes que fizeram o primeiro pedido nesse dia
     */
    private function firstOrderDays(Period $period, ?array $storeIds): array
    {
        $firsts = DB::table('orders')
            ->when($storeIds !== null, fn ($q) => $q->whereIn('store_id', $storeIds))
            ->selectRaw('user_id, MIN(placed_at) AS first_at')
            ->groupBy('user_id')
            ->havingRaw('MIN(placed_at) >= ? AND MIN(placed_at) < ?', [$period->start(), $period->end()]);

        return DB::query()->fromSub($firsts, 'f')
            ->selectRaw("(f.first_at AT TIME ZONE 'Africa/Maputo')::date AS day, COUNT(*) AS total")
            ->groupByRaw('1')
            ->pluck('total', 'day')
            ->map(fn ($v): int => (int) $v)
            ->all();
    }

    /**
     * Numerário que os entregadores têm em mãos (cobrado menos entregue à Yafika).
     *
     * @return array{held_minor: int, limit_minor: int|null, over_limit: int}
     */
    private function cashHeld(): array
    {
        $collected = DB::table('deliveries AS d')
            ->join('orders AS o', 'o.id', '=', 'd.order_id')
            ->where('d.status', 'delivered')->where('o.payment_method', 'cash')->whereNotNull('d.courier_id')
            ->selectRaw('d.courier_id AS id, SUM(o.total_minor)::bigint AS total')
            ->groupBy('d.courier_id')
            ->pluck('total', 'id');

        $remitted = DB::table('cash_remittances')
            ->selectRaw('courier_id AS id, SUM(CASE WHEN reversal_of_id IS NULL THEN amount_minor ELSE -amount_minor END)::bigint AS total')
            ->groupBy('courier_id')
            ->pluck('total', 'id');

        $limit = app(CashControlService::class)->limit();
        $held = 0;
        $over = 0;

        foreach ($collected as $courierId => $total) {
            $now = max(0, (int) $total - (int) ($remitted[$courierId] ?? 0));
            $held += $now;

            if ($limit !== null && $now > $limit) {
                $over++;
            }
        }

        return ['held_minor' => $held, 'limit_minor' => $limit, 'over_limit' => $over];
    }

    /**
     * Guarda o resultado um minuto, por período e lojas.
     *
     * @template T
     *
     * @param  list<int>|null  $storeIds
     * @param  \Closure(): T  $compute
     * @return T
     */
    private function remember(string $name, Period $period, ?array $storeIds, \Closure $compute): mixed
    {
        if (app()->runningUnitTests()) {
            return $compute();
        }

        $ids = $storeIds === null ? 'all' : implode(',', $storeIds);
        $key = 'dash:'.$name.':'.$period->from->format('Ymd').':'.$period->to->format('Ymd').':'.md5($ids);

        return Cache::remember($key, self::CACHE_SECONDS, $compute);
    }
}
