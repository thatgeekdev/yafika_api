<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Relatórios de vendas (parceiro) e indicadores da operação (equipa).
 *
 * Os dias contam-se em Africa/Maputo e pela hora em que o pedido foi feito.
 */
class ReportService
{
    private const TZ = 'Africa/Maputo';

    private const DAY = "(placed_at AT TIME ZONE 'Africa/Maputo')::date";

    /**
     * Vendas por dia das lojas do parceiro. "Vendas" são os pedidos concluídos (sem entrega);
     * recusados e cancelados contam à parte.
     *
     * @return array{days: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function partnerSales(User $partner, string $from, string $to, ?int $storeId): array
    {
        $query = Order::query()->managedBy($partner);

        if ($storeId !== null) {
            $query->where('store_id', $storeId);
        }

        return $this->salesByDay($query, $from, $to);
    }

    /**
     * Vendas por dia de toda a plataforma (indicadores).
     *
     * @return array{days: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function platformSales(string $from, string $to): array
    {
        return $this->salesByDay(Order::query(), $from, $to);
    }

    /**
     * @param  Builder<Order>  $base
     * @return array{days: list<array<string, mixed>>, totals: array<string, int>}
     */
    private function salesByDay(Builder $base, string $from, string $to): array
    {
        [$start, $end] = $this->range($from, $to);

        $rows = $base
            ->where('placed_at', '>=', $start)
            ->where('placed_at', '<', $end)
            ->selectRaw(self::DAY.' AS day')
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS completed', [OrderStatus::Completed->value])
            ->selectRaw('COALESCE(SUM(items_subtotal_minor) FILTER (WHERE status = ?), 0) AS sales_minor', [OrderStatus::Completed->value])
            ->selectRaw('COALESCE(SUM(commission_minor) FILTER (WHERE status = ?), 0) AS commission_minor', [OrderStatus::Completed->value])
            ->selectRaw('COALESCE(SUM(store_amount_minor) FILTER (WHERE status = ?), 0) AS store_amount_minor', [OrderStatus::Completed->value])
            ->selectRaw('COALESCE(SUM(total_minor) FILTER (WHERE status = ?), 0) AS total_minor', [OrderStatus::Completed->value])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS rejected', [OrderStatus::Rejected->value])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS cancelled', [OrderStatus::Cancelled->value])
            ->selectRaw('COUNT(*) AS orders')
            ->groupByRaw(self::DAY)
            ->orderByRaw(self::DAY)
            ->toBase()
            ->get();

        $days = $rows->map(fn (object $r): array => [
            'date' => (string) $r->day,
            'orders' => (int) $r->orders,
            'completed' => (int) $r->completed,
            'rejected' => (int) $r->rejected,
            'cancelled' => (int) $r->cancelled,
            'sales_minor' => (int) $r->sales_minor,
            'commission_minor' => (int) $r->commission_minor,
            'store_amount_minor' => (int) $r->store_amount_minor,
            'total_minor' => (int) $r->total_minor,
        ])->all();

        $totals = [];
        foreach (['orders', 'completed', 'rejected', 'cancelled', 'sales_minor', 'commission_minor', 'store_amount_minor', 'total_minor'] as $key) {
            $totals[$key] = (int) array_sum(array_column($days, $key));
        }

        return ['days' => $days, 'totals' => $totals];
    }

    /**
     * Extracto de liquidações das lojas do parceiro.
     *
     * @return list<array<string, mixed>>
     */
    public function partnerStatement(User $partner, ?int $storeId): array
    {
        $rows = DB::table('settlement_lines AS l')
            ->join('settlement_batches AS b', 'b.id', '=', 'l.batch_id')
            ->join('stores AS s', 's.id', '=', 'l.account_id')
            ->where('l.account_type', 'store')
            ->whereIn('l.account_id', DB::table('store_members')->where('user_id', $partner->id)->select('store_id'))
            ->when($storeId !== null, fn (\Illuminate\Database\Query\Builder $q) => $q->where('l.account_id', $storeId))
            ->orderByDesc('b.period_start')
            ->orderBy('s.name')
            ->limit(200)
            ->get(['b.id AS batch_id', 'b.period_start', 'b.period_end', 'b.status', 'b.paid_at', 'b.payment_reference',
                'l.account_id AS store_id', 's.name AS store_name', 'l.orders_count', 'l.sales_minor', 'l.commission_minor', 'l.net_minor']);

        return $rows->map(fn (object $r): array => [
            'batch_id' => (int) $r->batch_id,
            'store_id' => (int) $r->store_id,
            'store_name' => (string) $r->store_name,
            'period_start' => (string) $r->period_start,
            'period_end' => (string) $r->period_end,
            'status' => (string) $r->status,
            'paid_at' => $r->paid_at !== null ? CarbonImmutable::parse($r->paid_at)->toIso8601String() : null,
            'payment_reference' => $r->payment_reference,
            'orders_count' => (int) $r->orders_count,
            'sales_minor' => (int) $r->sales_minor,
            'commission_minor' => (int) $r->commission_minor,
            'net_minor' => (int) $r->net_minor,
        ])->all();
    }

    /**
     * Indicadores da operação num período.
     *
     * @return array<string, mixed>
     */
    public function indicators(string $from, string $to): array
    {
        [$start, $end] = $this->range($from, $to);
        $sales = $this->platformSales($from, $to);
        $totals = $sales['totals'];

        $closed = $totals['completed'] + $totals['rejected'] + $totals['cancelled'];

        // Minutos entre o pedido e a entrega, só nas entregas concluídas do período.
        $avgSeconds = DB::table('deliveries AS d')
            ->join('orders AS o', 'o.id', '=', 'd.order_id')
            ->where('d.status', 'delivered')
            ->where('o.placed_at', '>=', $start)
            ->where('o.placed_at', '<', $end)
            ->selectRaw('AVG(EXTRACT(EPOCH FROM (d.delivered_at - o.placed_at))) AS secs')
            ->value('secs');

        $freshFrom = now()->subMinutes((int) config('delivery.location_fresh_minutes', 10));

        return [
            'period' => ['from' => $from, 'to' => $to],
            'orders' => $totals['orders'],
            'completed' => $totals['completed'],
            'rejected' => $totals['rejected'],
            'cancelled' => $totals['cancelled'],
            'orders_value_minor' => $totals['total_minor'],
            'commission_minor' => $totals['commission_minor'],
            // Em pontos base (1 250 = 12,50 %) para não usar decimais.
            'cancellation_rate_bps' => $closed > 0 ? intdiv(($totals['rejected'] + $totals['cancelled']) * 10000, $closed) : 0,
            'avg_delivery_minutes' => $avgSeconds !== null ? (int) round(((float) $avgSeconds) / 60) : null,
            'couriers_online' => (int) DB::table('courier_presence')->where('is_online', true)->where('located_at', '>=', $freshFrom)->count(),
            'days' => $sales['days'],
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from, self::TZ)->startOfDay();
        $end = CarbonImmutable::parse($to, self::TZ)->addDay()->startOfDay();

        return [$start->utc(), $end->utc()];
    }
}
