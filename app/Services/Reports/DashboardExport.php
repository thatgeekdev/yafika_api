<?php

namespace App\Services\Reports;

use App\Filament\Support\Painel;
use App\Support\DecimalInput;

/**
 * O dashboard em CSV para o Excel: indicadores com a variação, dia a dia e por loja.
 * Ponto e vírgula e BOM, para as colunas e os acentos abrirem certos em português.
 */
class DashboardExport
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    /**
     * @param  list<int>|null  $storeIds
     */
    public function csv(Period $period, ?array $storeIds, bool $withMoney, string $title): string
    {
        $now = $this->metrics->kpis($period, $storeIds);
        $before = $this->metrics->kpis($period->previous(), $storeIds);
        $daily = $this->metrics->daily($period, $storeIds);
        $mt = fn (int $minor): string => DecimalInput::fromScaled($minor, 2);
        $change = fn (string $key): string => ($c = $this->metrics->change($now[$key], $before[$key])) === null ? '—' : Painel::pctChange($c);

        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");

        $put = function (array $row) use ($out): void {
            fputcsv($out, $row, ';');
        };

        $put([$title, 'Período', $period->label()]);
        $put(['', 'Período anterior', $period->previous()->label()]);
        $put([]);
        $put(['Indicador', 'Período', 'Período anterior', 'Variação']);
        $put(['Pedidos', $now['orders'], $before['orders'], $change('orders')]);
        $put(['Pedidos concluídos', $now['completed'], $before['completed'], $change('completed')]);
        $put(['Vendas de produtos (MT)', $mt($now['sales_minor']), $mt($before['sales_minor']), $change('sales_minor')]);
        $put(['Ticket médio (MT)', $mt($now['avg_ticket_minor']), $mt($before['avg_ticket_minor']), $change('avg_ticket_minor')]);

        if ($withMoney) {
            $put(['Comissão da Yafika (MT)', $mt($now['commission_minor']), $mt($before['commission_minor']), $change('commission_minor')]);

            if ($storeIds === null) {
                $put(['Receita da Yafika (MT)', $mt($now['revenue_minor']), $mt($before['revenue_minor']), $change('revenue_minor')]);
            }
        }

        $put(['Recusados e cancelados', Painel::pct($now['cancellation_bps']), Painel::pct($before['cancellation_bps']), $change('cancellation_bps')]);
        $put(['Tempo médio até à entrega', Painel::minutes($now['avg_delivery_minutes']), Painel::minutes($before['avg_delivery_minutes']), $change('avg_delivery_minutes')]);
        $put(['Tempo médio de preparação', Painel::minutes($now['avg_prep_minutes']), Painel::minutes($before['avg_prep_minutes']), $change('avg_prep_minutes')]);
        $put(['Clientes novos', $now['new_customers'], $before['new_customers'], $change('new_customers')]);
        $put(['Avaliação média', Painel::rating($now['rating_x100']), Painel::rating($before['rating_x100']), $change('rating_x100')]);
        $put([]);
        $put(['Dia', 'Pedidos', 'Concluídos', 'Vendas (MT)', 'Clientes novos']);

        foreach ($daily['dates'] as $i => $date) {
            $put([
                substr($date, 8, 2).'/'.substr($date, 5, 2).'/'.substr($date, 0, 4),
                $daily['orders'][$i],
                $daily['completed'][$i],
                $mt($daily['sales_minor'][$i]),
                $daily['new_customers'][$i],
            ]);
        }

        $put([]);
        $put(['Loja', 'Pedidos', 'Concluídos', 'Vendas (MT)', 'Recusados e cancelados', 'Avaliação']);

        foreach ($this->metrics->topStores($period, $storeIds, 50) as $s) {
            $put([$s['name'], $s['orders'], $s['completed'], $mt((int) $s['sales_minor']), Painel::pct((int) $s['lost_bps']), Painel::rating($s['rating_x100'] !== null ? (int) $s['rating_x100'] : null)]);
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
