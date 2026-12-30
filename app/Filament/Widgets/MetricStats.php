<?php

namespace App\Filament\Widgets;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\Painel;
use App\Models\Store;
use App\Services\Commissions\CommissionReceivableService;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Cartões de indicadores dos dashboards. Um só widget com vários grupos:
 *
 * - kpis: os números do período, com a variação face ao período anterior e um minigráfico;
 * - now: o que está a acontecer agora (só administrador);
 * - queue: o que a loja tem de fazer já (loja);
 * - money: comissões a receber, liquidações por pagar, comissão devida (só quem pode ver dinheiro).
 */
class MetricStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    public string $scope = DashboardScope::ADMIN;

    public string $group = 'kpis';

    protected int|string|array $columnSpan = 'full';

    protected function getPollingInterval(): ?string
    {
        return in_array($this->group, ['now', 'queue'], true) ? '30s' : null;
    }

    protected function getColumns(): int|array|null
    {
        return ['default' => 2, 'md' => 3, 'xl' => $this->group === 'kpis' ? 4 : 3];
    }

    protected function getStats(): array
    {
        $ids = DashboardScope::storeIds($this->scope, $this->pageFilters);
        $metrics = app(DashboardMetrics::class);

        $stats = match ($this->group) {
            'now' => $this->now($metrics),
            'queue' => $this->queue($metrics, $ids ?? []),
            'money' => $this->money($metrics, $ids),
            default => $this->kpis($metrics, Period::fromFilters($this->pageFilters), $ids),
        };

        foreach ($stats as $stat) {
            $icon = self::ICONS[(string) $stat->getLabel()] ?? null;

            if ($icon !== null) {
                $stat->icon($icon);
            }
        }

        return $stats;
    }

    /** Um ícone por indicador, para ler o painel de relance. */
    private const ICONS = [
        'Pedidos' => 'heroicon-o-shopping-bag',
        'Vendas (produtos)' => 'heroicon-o-banknotes',
        'Receita da Yafika' => 'heroicon-o-currency-dollar',
        'Comissão da Yafika' => 'heroicon-o-receipt-percent',
        'Ticket médio' => 'heroicon-o-calculator',
        'Cancelados e recusados' => 'heroicon-o-x-circle',
        'Recusados e cancelados' => 'heroicon-o-x-circle',
        'Tempo até à entrega' => 'heroicon-o-truck',
        'Tempo de preparação' => 'heroicon-o-clock',
        'Clientes novos' => 'heroicon-o-user-plus',
        'Avaliação média' => 'heroicon-o-star',
        'Entregas por atribuir' => 'heroicon-o-map-pin',
        'Pedidos em curso' => 'heroicon-o-arrow-path',
        'Entregadores online' => 'heroicon-o-signal',
        'Reclamações abertas' => 'heroicon-o-lifebuoy',
        'Numerário com entregadores' => 'heroicon-o-wallet',
        'Pedidos à espera da sua resposta' => 'heroicon-o-bell-alert',
        'Pagamentos por confirmar' => 'heroicon-o-credit-card',
        'Em preparação ou prontos' => 'heroicon-o-fire',
        'Comissões a receber das lojas' => 'heroicon-o-receipt-percent',
        'Liquidações por pagar' => 'heroicon-o-document-currency-dollar',
        'Comissão por pagar à Yafika' => 'heroicon-o-receipt-percent',
        'Comissão já paga' => 'heroicon-o-check-badge',
    ];

    /**
     * @param  list<int>|null  $ids
     * @return list<Stat>
     */
    private function kpis(DashboardMetrics $metrics, Period $period, ?array $ids): array
    {
        $now = $metrics->kpis($period, $ids);
        $before = $metrics->kpis($period->previous(), $ids);
        $daily = $metrics->daily($period, $ids);
        $money = DashboardScope::canSeeMoney($this->scope);
        $admin = $this->scope === DashboardScope::ADMIN;

        $stats = [
            $this->stat('Pedidos', (string) $now['orders'], $metrics->change($now['orders'], $before['orders']), $daily['orders']),
            $this->stat('Vendas (produtos)', Painel::mt($now['sales_minor']), $metrics->change($now['sales_minor'], $before['sales_minor']), $daily['sales_minor']),
        ];

        if ($admin && $money) {
            $stats[] = $this->stat('Receita da Yafika', Painel::mt($now['revenue_minor']), $metrics->change($now['revenue_minor'], $before['revenue_minor']), [], hint: 'Comissão mais a parte da Yafika na entrega');
        } elseif (! $admin && $money) {
            $stats[] = $this->stat('Comissão da Yafika', Painel::mt($now['commission_minor']), $metrics->change($now['commission_minor'], $before['commission_minor']), [], lowerIsBetter: true, hint: 'Sobre os pedidos concluídos');
        }

        $stats[] = $this->stat('Ticket médio', Painel::mt($now['avg_ticket_minor']), $metrics->change($now['avg_ticket_minor'], $before['avg_ticket_minor']));
        $stats[] = $this->stat(
            $admin ? 'Cancelados e recusados' : 'Recusados e cancelados',
            Painel::pct($now['cancellation_bps']),
            $metrics->change($now['cancellation_bps'], $before['cancellation_bps']),
            lowerIsBetter: true,
            hint: 'Dos pedidos já fechados',
        );

        if ($admin) {
            $stats[] = $this->stat('Tempo até à entrega', Painel::minutes($now['avg_delivery_minutes']), $metrics->change($now['avg_delivery_minutes'], $before['avg_delivery_minutes']), lowerIsBetter: true, hint: 'Do pedido à entrega');
        } else {
            $stats[] = $this->stat('Tempo de preparação', Painel::minutes($now['avg_prep_minutes']), $metrics->change($now['avg_prep_minutes'], $before['avg_prep_minutes']), lowerIsBetter: true, hint: 'Da aceitação a "pronto"');
        }

        $stats[] = $this->stat('Clientes novos', (string) $now['new_customers'], $metrics->change($now['new_customers'], $before['new_customers']), $daily['new_customers'], hint: 'Primeiro pedido neste período');
        $stats[] = $this->stat('Avaliação média', Painel::rating($now['rating_x100']), $metrics->change($now['rating_x100'], $before['rating_x100']), hint: $now['rating_count'].' avaliações no período');

        return $stats;
    }

    /**
     * @return list<Stat>
     */
    private function now(DashboardMetrics $metrics): array
    {
        $r = $metrics->realtime();
        $money = DashboardScope::canSeeMoney(DashboardScope::ADMIN);

        $stats = [
            Stat::make('Entregas por atribuir', (string) $r['unassigned'])
                ->description($r['unassigned_late'] > 0 ? $r['unassigned_late'].' à espera há mais de '.DashboardMetrics::LATE_MINUTES.' min' : 'Nenhuma atrasada')
                ->color($r['unassigned_late'] > 0 ? 'danger' : ($r['unassigned'] > 0 ? 'warning' : 'success')),
            Stat::make('Pedidos em curso', (string) $r['active_orders'])->description('Ainda não concluídos')->color('gray'),
            Stat::make('Entregadores online', (string) $r['couriers_online'])
                ->description($r['unassigned'] > $r['couriers_online'] ? 'Menos do que as entregas à espera' : 'Com localização recente')
                ->color($r['couriers_online'] === 0 ? 'danger' : 'success'),
            Stat::make('Reclamações abertas', (string) $r['open_tickets'])->description('Por tratar')->color($r['open_tickets'] > 0 ? 'warning' : 'success'),
        ];

        if ($money) {
            $limit = $r['cash_limit_minor'];
            $stats[] = Stat::make('Numerário com entregadores', Painel::mt($r['cash_held_minor']))
                ->description($r['couriers_over_limit'] > 0
                    ? $r['couriers_over_limit'].' acima do limite'
                    : ($limit !== null ? 'Limite por entregador: '.Painel::mt($limit) : 'Sem limite definido'))
                ->color($r['couriers_over_limit'] > 0 ? 'danger' : 'gray');
        }

        return $stats;
    }

    /**
     * @param  list<int>  $ids
     * @return list<Stat>
     */
    private function queue(DashboardMetrics $metrics, array $ids): array
    {
        $q = $metrics->storeQueue($ids);

        return [
            Stat::make('Pedidos à espera da sua resposta', (string) $q['to_accept'])
                ->description($q['to_accept'] > 0 ? 'Abra "Pedidos" para aceitar ou recusar' : 'Tudo respondido')
                ->color($q['to_accept'] > 0 ? 'warning' : 'success'),
            Stat::make('Pagamentos por confirmar', (string) $q['payments_to_confirm'])
                ->description($q['payments_to_confirm'] > 0 ? 'Confira o M-Pesa e carregue em "Recebi o pagamento"' : 'Nenhum')
                ->color($q['payments_to_confirm'] > 0 ? 'warning' : 'success'),
            Stat::make('Em preparação ou prontos', (string) $q['preparing'])->description('Aceites e ainda não entregues')->color('gray'),
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @return list<Stat>
     */
    private function money(DashboardMetrics $metrics, ?array $ids): array
    {
        if (! DashboardScope::canSeeMoney($this->scope)) {
            return [];
        }

        if ($this->scope === DashboardScope::ADMIN) {
            $m = $metrics->money();

            return [
                Stat::make('Comissões a receber das lojas', Painel::mt($m['commission_balance_minor']))
                    ->description($m['stores_owing'].' '.($m['stores_owing'] === 1 ? 'loja deve' : 'lojas devem').' (pagamento directo)')
                    ->color($m['commission_balance_minor'] > 0 ? 'warning' : 'success'),
                Stat::make('Liquidações por pagar', (string) $m['settlements_to_pay'])
                    ->description('Total '.Painel::mt($m['settlements_to_pay_minor']).' a pagar a lojas e entregadores')
                    ->color($m['settlements_to_pay'] > 0 ? 'warning' : 'success'),
            ];
        }

        $service = app(CommissionReceivableService::class);
        $stores = Store::query()->whereIn('id', $ids ?? [])->get();
        $balance = (int) $stores->sum(fn (Store $s): int => $service->balanceFor($s));
        $received = (int) $stores->sum(fn (Store $s): int => $service->receivedFor($s));

        return [
            Stat::make('Comissão por pagar à Yafika', Painel::mt(max(0, $balance)))
                ->description('Dos pedidos de pagamento directo concluídos')
                ->color($balance > 0 ? 'warning' : 'success'),
            Stat::make('Comissão já paga', Painel::mt($received))->description('De sempre')->color('gray'),
        ];
    }

    /**
     * @param  list<int>  $chart
     */
    private function stat(string $label, string $value, ?int $change = null, array $chart = [], bool $lowerIsBetter = false, ?string $hint = null): Stat
    {
        $stat = Stat::make($label, $value);

        if ($change === null) {
            $stat->description($hint ?? 'Sem período anterior para comparar')->color('gray');
        } else {
            $good = $lowerIsBetter ? $change <= 0 : $change >= 0;
            $stat->description(Painel::pctChange($change).' face ao período anterior')
                ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($change === 0 ? 'gray' : ($good ? 'success' : 'danger'));
        }

        if (count($chart) > 1) {
            $stat->chart(array_map(floatval(...), $chart));
        }

        return $stat;
    }
}
