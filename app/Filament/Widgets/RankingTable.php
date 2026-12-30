<?php

namespace App\Filament\Widgets;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\HtmlTable;
use App\Filament\Support\OrderPanel;
use App\Filament\Support\Painel;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\HtmlString;

/**
 * Tabelas dos dashboards (propriedade $ranking): indicators, money, daily, stores,
 * couriers, products, unsold, comparison. Cada uma é uma tabela com cabeçalho, valores
 * alinhados à direita e, onde faz sentido, linha de totais.
 */
class RankingTable extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.ranking-table';

    protected int|string|array $columnSpan = 'full';

    public string $scope = DashboardScope::ADMIN;

    public string $ranking = 'stores';

    public function icon(): string
    {
        return match ($this->ranking) {
            'indicators' => 'heroicon-o-chart-bar',
            'money' => 'heroicon-o-banknotes',
            'daily' => 'heroicon-o-calendar-days',
            'couriers' => 'heroicon-o-truck',
            'products' => 'heroicon-o-shopping-bag',
            'unsold' => 'heroicon-o-archive-box-x-mark',
            default => 'heroicon-o-building-storefront',
        };
    }

    /**
     * @return array{heading: string, description: string, html: HtmlString}
     */
    public function table(): array
    {
        $ids = DashboardScope::storeIds($this->scope, $this->pageFilters);
        $period = Period::fromFilters($this->pageFilters);
        $metrics = app(DashboardMetrics::class);

        return match ($this->ranking) {
            'indicators' => $this->indicators($metrics, $period, $ids),
            'money' => $this->money($metrics, $period, $ids),
            'daily' => $this->daily($metrics, $period, $ids),
            'couriers' => [
                'heading' => 'Entregadores com mais entregas',
                'description' => $period->label(),
                'html' => HtmlTable::render(
                    [['label' => 'Entregador'], ['label' => 'Entregas', 'num' => true], ['label' => 'Tempo médio', 'num' => true], ['label' => 'Avaliação', 'num' => true]],
                    array_map(fn (array $c): array => [(string) $c['name'], (string) $c['deliveries'], Painel::minutes($c['avg_minutes']), Painel::rating($c['rating_x100'])], $metrics->topCouriers($period)),
                    empty: 'Ainda não houve entregas neste período.',
                ),
            ],
            'products' => [
                'heading' => 'Produtos mais vendidos',
                'description' => $period->label(),
                'html' => HtmlTable::render(
                    [['label' => 'Produto'], ['label' => 'Unidades', 'num' => true], ['label' => 'Vendas', 'num' => true]],
                    array_map(fn (array $p): array => [$p['name'], (string) $p['quantity'], Painel::mt($p['sales_minor'])], $metrics->topProducts($period, $ids)),
                    empty: 'Ainda não há vendas neste período.',
                ),
            ],
            'unsold' => [
                'heading' => 'Produtos à venda que não venderam',
                'description' => $period->label(),
                'html' => HtmlTable::render(
                    [['label' => 'Produto']],
                    array_map(fn (string $name): array => [$name], $metrics->unsoldProducts($period, $ids ?? [])),
                    empty: 'Todos os produtos à venda tiveram vendas. Bom sinal!',
                ),
            ],
            'comparison' => $this->stores('As minhas lojas lado a lado', $period, $metrics->storeComparison($period, $ids ?? [])),
            default => $this->stores('Lojas que mais vendem', $period, $metrics->topStores($period, $ids, 10)),
        };
    }

    /**
     * @param  list<int>|null  $ids
     * @return array{heading: string, description: string, html: HtmlString}
     */
    private function indicators(DashboardMetrics $metrics, Period $period, ?array $ids): array
    {
        $now = $metrics->kpis($period, $ids);
        $before = $metrics->kpis($period->previous(), $ids);
        $seeMoney = DashboardScope::canSeeMoney($this->scope);

        // [rótulo, chave, formatador, "melhor é menos"]
        $defs = [
            ['Pedidos recebidos', 'orders', fn ($v): string => (string) $v, false],
            ['Pedidos concluídos', 'completed', fn ($v): string => (string) $v, false],
            ['Vendas de produtos', 'sales_minor', fn ($v): string => Painel::mt($v), false],
            ['Valor médio por pedido', 'avg_ticket_minor', fn ($v): string => Painel::mt($v), false],
            ['Recusados e cancelados', 'cancellation_bps', fn ($v): string => Painel::pct($v), true],
            ['Tempo de preparação', 'avg_prep_minutes', fn ($v): string => Painel::minutes($v), true],
            ['Tempo até à entrega', 'avg_delivery_minutes', fn ($v): string => Painel::minutes($v), true],
            ['Avaliação da loja', 'rating_x100', fn ($v): string => Painel::rating($v), false],
            ['Clientes novos', 'new_customers', fn ($v): string => (string) $v, false],
        ];

        if ($seeMoney) {
            $defs[] = $this->scope === DashboardScope::ADMIN
                ? ['Receita da Yafika', 'revenue_minor', fn ($v): string => Painel::mt($v), false]
                : ['Comissão paga à Yafika', 'commission_minor', fn ($v): string => Painel::mt($v), true];
        }

        $rows = array_map(function (array $d) use ($metrics, $now, $before): array {
            [$label, $key, $format, $lowerIsBetter] = $d;
            $current = $now[$key];
            $previous = $before[$key];
            $change = $metrics->change($current, $previous);

            $badge = $change === null
                ? '—'
                : HtmlTable::badge(Painel::pctChange($change), $change === 0 ? '' : (($change > 0) !== $lowerIsBetter ? 'ok' : 'bad'));

            return [$label, $current === null ? '—' : $format($current), $previous === null ? '—' : $format($previous), $badge];
        }, $defs);

        return [
            'heading' => 'Indicadores do período',
            'description' => $period->label().', comparado com o período anterior',
            'html' => HtmlTable::render(
                [['label' => 'Indicador'], ['label' => 'Período', 'num' => true], ['label' => 'Anterior', 'num' => true], ['label' => 'Variação', 'num' => true]],
                $rows,
            ),
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @return array{heading: string, description: string, html: HtmlString}
     */
    private function money(DashboardMetrics $metrics, Period $period, ?array $ids): array
    {
        $flows = $metrics->moneyFlows($period, $ids);
        $admin = $this->scope === DashboardScope::ADMIN;
        $see = DashboardScope::canSeeMoney($this->scope);

        $columns = [['label' => 'Forma de pagamento'], ['label' => 'Pedidos', 'num' => true]];
        $keys = ['orders'];

        if ($admin) {
            $columns = [...$columns, ['label' => 'Produtos (para as lojas)', 'num' => true], ['label' => 'Entregas (para os entregadores)', 'num' => true]];
            array_push($keys, 'products_minor', 'delivery_minor');

            if ($see) {
                $columns = [...$columns, ['label' => 'Parte da Yafika na entrega', 'num' => true], ['label' => 'Comissão da Yafika', 'num' => true]];
                array_push($keys, 'platform_delivery_minor', 'commission_minor');
            }

            $columns[] = ['label' => 'Total cobrado aos clientes', 'num' => true];
            $keys[] = 'total_minor';
        } else {
            $columns[] = ['label' => 'Produtos vendidos', 'num' => true];
            $keys[] = 'products_minor';

            if ($see) {
                $columns = [...$columns, ['label' => 'Comissão da Yafika', 'num' => true], ['label' => 'Fica consigo', 'num' => true]];
                array_push($keys, 'commission_minor', 'store_minor');
            }
        }

        $cell = fn (string $key, int $value): string => $key === 'orders' ? (string) $value : Painel::mt($value);

        $rows = array_map(function (array $f) use ($keys, $cell): array {
            $row = [OrderPanel::METHOD[$f['method']] ?? $f['method']];

            foreach ($keys as $k) {
                $row[] = $cell($k, $f[$k]);
            }

            return $row;
        }, $flows);

        $footer = null;

        if (count($flows) > 1) {
            $footer = ['Total'];

            foreach ($keys as $k) {
                $footer[] = $cell($k, array_sum(array_column($flows, $k)));
            }
        }

        return [
            'heading' => $admin ? 'Dinheiro por forma de pagamento' : 'Vendas por forma de pagamento',
            'description' => $period->label().', só pedidos concluídos. '.($admin ? 'Os produtos são das lojas e a entrega é do entregador; a Yafika fica com a comissão e a sua parte da entrega.' : 'A entrega é do entregador e não entra nas suas contas.'),
            'html' => HtmlTable::render($columns, $rows, $footer, 'Ainda não há pedidos concluídos neste período.'),
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @return array{heading: string, description: string, html: HtmlString}
     */
    private function daily(DashboardMetrics $metrics, Period $period, ?array $ids): array
    {
        $d = $metrics->daily($period, $ids);
        $rows = [];

        foreach (array_keys($d['dates']) as $i) {
            if ($d['orders'][$i] === 0 && $d['new_customers'][$i] === 0) {
                continue;
            }

            $date = $d['dates'][$i];
            $rows[] = [substr($date, 8, 2).'/'.substr($date, 5, 2).'/'.substr($date, 0, 4), (string) $d['orders'][$i], (string) $d['completed'][$i], Painel::mt($d['sales_minor'][$i]), (string) $d['new_customers'][$i]];
        }

        $footer = count($rows) > 1
            ? ['Total', (string) array_sum($d['orders']), (string) array_sum($d['completed']), Painel::mt(array_sum($d['sales_minor'])), (string) array_sum($d['new_customers'])]
            : null;

        return [
            'heading' => 'Movimento por dia',
            'description' => $period->label().', só os dias com pedidos',
            'html' => HtmlTable::render(
                [['label' => 'Dia'], ['label' => 'Pedidos', 'num' => true], ['label' => 'Concluídos', 'num' => true], ['label' => 'Vendas de produtos', 'num' => true], ['label' => 'Clientes novos', 'num' => true]],
                array_reverse($rows),
                $footer,
                'Ainda não há pedidos neste período.',
            ),
        ];
    }

    /**
     * @param  list<array<string, int|string|null>>  $stores
     * @return array{heading: string, description: string, html: HtmlString}
     */
    private function stores(string $heading, Period $period, array $stores): array
    {
        $rows = array_map(fn (array $s): array => [
            (string) $s['name'],
            (string) $s['orders'],
            (string) $s['completed'],
            Painel::mt((int) $s['sales_minor']),
            Painel::pct((int) $s['lost_bps']),
            Painel::rating($s['rating_x100'] !== null ? (int) $s['rating_x100'] : null),
        ], $stores);

        return [
            'heading' => $heading,
            'description' => $period->label(),
            'html' => HtmlTable::render(
                [['label' => 'Loja'], ['label' => 'Pedidos', 'num' => true], ['label' => 'Concluídos', 'num' => true], ['label' => 'Vendas', 'num' => true], ['label' => 'Recusados e cancelados', 'num' => true], ['label' => 'Avaliação', 'num' => true]],
                $rows,
                empty: 'Ainda não há pedidos neste período.',
            ),
        ];
    }
}
