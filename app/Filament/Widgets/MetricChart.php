<?php

namespace App\Filament\Widgets;

use App\Filament\Support\DashboardScope;
use App\Filament\Support\Painel;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Period;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Gráficos dos dashboards. Um só widget com várias métricas (propriedade $metric):
 * orders, sales, hours, status, payment, stores, neighborhoods, customers, tickets.
 *
 * As cores seguem a marca da Yafika. Os valores em dinheiro desenham-se em MT inteiros:
 * é só para ver; os números certos estão nos cartões e nas tabelas.
 */
class MetricChart extends ChartWidget
{
    use InteractsWithPageFilters;

    public const WINE = '#780E22';

    public const GOLD = '#E9B44C';

    public const GREEN = '#3FAE62';

    public const GREY = '#9CA3AF';

    private const PALETTE = ['#780E22', '#E9B44C', '#3FAE62', '#2563EB', '#A3243F', '#9CA3AF', '#F3A11A', '#0EA5E9'];

    public string $scope = DashboardScope::ADMIN;

    public string $metric = 'orders';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    public function getHeading(): string|Htmlable|null
    {
        return match ($this->metric) {
            'orders' => 'Pedidos por dia',
            'sales' => 'Vendas por dia (MT)',
            'hours' => 'Horas de maior movimento',
            'status' => 'Estado dos pedidos',
            'payment' => 'Forma de pagamento',
            'stores' => $this->scope === DashboardScope::ADMIN ? 'Lojas que mais vendem (MT)' : 'Vendas por loja (MT)',
            'neighborhoods' => 'Bairros que mais pedem',
            'customers' => 'Clientes novos por dia',
            'tickets' => 'Reclamações por tipo',
            default => null,
        };
    }

    public function getColumnSpan(): int|string|array
    {
        return in_array($this->metric, ['orders', 'sales'], true) ? 'full' : 1;
    }

    protected function getType(): string
    {
        return match ($this->metric) {
            'orders', 'customers' => 'line',
            'status', 'payment', 'tickets' => 'doughnut',
            default => 'bar',
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        $doughnut = in_array($this->metric, ['status', 'payment', 'tickets'], true);
        $horizontal = in_array($this->metric, ['stores', 'neighborhoods'], true);

        $options = [
            'plugins' => ['legend' => ['display' => $doughnut || $this->metric === 'orders', 'position' => 'bottom']],
        ];

        if (! $doughnut) {
            $options['scales'] = ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]];
            $options['plugins']['legend']['display'] = $this->metric === 'orders';
        }

        if ($horizontal) {
            $options['indexAxis'] = 'y';
            $options['scales'] = ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $ids = DashboardScope::storeIds($this->scope, $this->pageFilters);
        $period = Period::fromFilters($this->pageFilters);
        $metrics = app(DashboardMetrics::class);

        return match ($this->metric) {
            'orders' => $this->orders($metrics->daily($period, $ids)),
            'sales' => $this->sales($metrics->daily($period, $ids)),
            'customers' => $this->customers($metrics->daily($period, $ids)),
            'hours' => $this->hours($metrics->byHour($period, $ids)),
            'status' => $this->slices($metrics->byStatus($period, $ids), Painel::ORDER),
            'payment' => $this->slices($metrics->byPayment($period, $ids), [
                'direct' => 'Pagamento directo',
                'cash' => 'Numerário',
                'mpesa' => 'M-Pesa',
            ]),
            'stores' => $this->stores($metrics->topStores($period, $ids, 10)),
            'neighborhoods' => $this->bars($metrics->topNeighborhoods($period, $ids), 'Pedidos'),
            'tickets' => $this->slices($metrics->ticketsByCategory($period), [
                'missing_item' => 'Item em falta',
                'wrong_item' => 'Item errado',
                'late' => 'Atraso',
                'quality' => 'Qualidade',
                'courier' => 'Entregador',
                'payment' => 'Pagamento',
                'other' => 'Outro',
            ]),
            default => ['datasets' => [], 'labels' => []],
        };
    }

    /**
     * @param  array<string, mixed>  $daily
     * @return array<string, mixed>
     */
    private function orders(array $daily): array
    {
        return [
            'labels' => $daily['labels'],
            'datasets' => [
                ['label' => 'Pedidos feitos', 'data' => $daily['orders'], 'borderColor' => self::WINE, 'backgroundColor' => 'rgba(120,14,34,0.12)', 'fill' => true, 'tension' => 0.3],
                ['label' => 'Concluídos', 'data' => $daily['completed'], 'borderColor' => self::GREEN, 'backgroundColor' => 'rgba(63,174,98,0.12)', 'fill' => true, 'tension' => 0.3],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $daily
     * @return array<string, mixed>
     */
    private function sales(array $daily): array
    {
        return [
            'labels' => $daily['labels'],
            'datasets' => [['label' => 'Vendas (MT)', 'data' => array_map(fn (int $m): int => intdiv($m, 100), $daily['sales_minor']), 'backgroundColor' => self::WINE, 'borderRadius' => 4]],
        ];
    }

    /**
     * @param  array<string, mixed>  $daily
     * @return array<string, mixed>
     */
    private function customers(array $daily): array
    {
        return [
            'labels' => $daily['labels'],
            'datasets' => [['label' => 'Clientes novos', 'data' => $daily['new_customers'], 'borderColor' => self::GOLD, 'backgroundColor' => 'rgba(233,180,76,0.2)', 'fill' => true, 'tension' => 0.3]],
        ];
    }

    /**
     * @param  list<int>  $hours
     * @return array<string, mixed>
     */
    private function hours(array $hours): array
    {
        return [
            'labels' => array_map(fn (int $h): string => sprintf('%02dh', $h), range(0, 23)),
            'datasets' => [['label' => 'Pedidos', 'data' => $hours, 'backgroundColor' => self::GOLD, 'borderRadius' => 3]],
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function slices(array $counts, array $labels): array
    {
        return [
            'labels' => array_map(fn (string $k): string => $labels[$k] ?? $k, array_keys($counts)),
            'datasets' => [['data' => array_values($counts), 'backgroundColor' => array_slice(self::PALETTE, 0, max(1, count($counts)))]],
        ];
    }

    /**
     * @param  list<array<string, int|string|null>>  $stores
     * @return array<string, mixed>
     */
    private function stores(array $stores): array
    {
        return [
            'labels' => array_map(fn (array $s): string => (string) $s['name'], $stores),
            'datasets' => [['label' => 'Vendas (MT)', 'data' => array_map(fn (array $s): int => intdiv((int) $s['sales_minor'], 100), $stores), 'backgroundColor' => self::WINE, 'borderRadius' => 4]],
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private function bars(array $counts, string $label): array
    {
        return [
            'labels' => array_keys($counts),
            'datasets' => [['label' => $label, 'data' => array_values($counts), 'backgroundColor' => self::GOLD, 'borderRadius' => 4]],
        ];
    }
}
