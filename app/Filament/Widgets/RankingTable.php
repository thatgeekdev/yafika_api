<?php

namespace App\Filament\Widgets;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\Painel;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Tabelas de classificação dos dashboards (propriedade $ranking):
 * stores, couriers, products, unsold, comparison.
 */
class RankingTable extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.ranking-table';

    protected int|string|array $columnSpan = 'full';

    public string $scope = DashboardScope::ADMIN;

    public string $ranking = 'stores';

    /**
     * @return array{heading: string, columns: list<string>, rows: list<list<string>>, empty: string}
     */
    public function table(): array
    {
        $ids = DashboardScope::storeIds($this->scope, $this->pageFilters);
        $period = Period::fromFilters($this->pageFilters);
        $metrics = app(DashboardMetrics::class);

        return match ($this->ranking) {
            'couriers' => [
                'heading' => 'Entregadores com mais entregas',
                'columns' => ['Entregador', 'Entregas', 'Tempo médio', 'Avaliação'],
                'rows' => array_map(fn (array $c): array => [(string) $c['name'], (string) $c['deliveries'], Painel::minutes($c['avg_minutes']), Painel::rating($c['rating_x100'])], $metrics->topCouriers($period)),
                'empty' => 'Ainda não houve entregas neste período.',
            ],
            'products' => [
                'heading' => 'Produtos mais vendidos',
                'columns' => ['Produto', 'Unidades', 'Vendas'],
                'rows' => array_map(fn (array $p): array => [$p['name'], (string) $p['quantity'], Painel::mt($p['sales_minor'])], $metrics->topProducts($period, $ids)),
                'empty' => 'Ainda não há vendas neste período.',
            ],
            'unsold' => [
                'heading' => 'Produtos à venda que não venderam neste período',
                'columns' => ['Produto'],
                'rows' => array_map(fn (string $name): array => [$name], $metrics->unsoldProducts($period, $ids ?? [])),
                'empty' => 'Todos os produtos à venda tiveram vendas. Bom sinal!',
            ],
            'comparison' => [
                'heading' => 'As minhas lojas lado a lado',
                'columns' => ['Loja', 'Pedidos', 'Concluídos', 'Vendas', 'Recusados e cancelados', 'Avaliação'],
                'rows' => array_map($this->storeRow(...), $metrics->storeComparison($period, $ids ?? [])),
                'empty' => 'Ainda não há pedidos neste período.',
            ],
            default => [
                'heading' => 'Lojas que mais vendem',
                'columns' => ['Loja', 'Pedidos', 'Concluídos', 'Vendas', 'Recusados e cancelados', 'Avaliação'],
                'rows' => array_map($this->storeRow(...), $metrics->topStores($period, $ids, 10)),
                'empty' => 'Ainda não há pedidos neste período.',
            ],
        };
    }

    /**
     * @param  array<string, int|string|null>  $s
     * @return list<string>
     */
    private function storeRow(array $s): array
    {
        return [
            (string) $s['name'],
            (string) $s['orders'],
            (string) $s['completed'],
            Painel::mt((int) $s['sales_minor']),
            Painel::pct((int) $s['lost_bps']),
            Painel::rating($s['rating_x100'] !== null ? (int) $s['rating_x100'] : null),
        ];
    }
}
