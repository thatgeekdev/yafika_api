<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\HtmlString;

/**
 * As tabelas da vista de um pedido (itens e valores), iguais no painel da Yafika e no da loja.
 * O dinheiro da Yafika (comissão e parte da entrega) só se mostra a quem pode vê-lo.
 */
final class OrderPanel
{
    public const METHOD = [
        'direct' => 'Directo (loja + entregador)',
        'cash' => 'Numerário',
        'mpesa' => 'M-Pesa',
    ];

    public static function items(Order $order): HtmlString
    {
        $rows = $order->items->map(function (OrderItem $item): array {
            $options = collect($item->options)
                ->map(fn (array $o): string => (string) ($o['name'] ?? '').((int) ($o['price_delta_minor'] ?? 0) !== 0 ? ' (+'.Painel::mt((int) $o['price_delta_minor']).')' : ''))
                ->filter()
                ->implode(', ');

            return [
                (string) $item->quantity.' ×',
                $item->name.($options !== '' ? ' — '.$options : ''),
                Painel::mt($item->unit_price_minor),
                Painel::mt($item->line_total_minor),
            ];
        })->all();

        return HtmlTable::render(
            [['label' => 'Qtd.'], ['label' => 'Produto'], ['label' => 'Preço unit.', 'num' => true], ['label' => 'Total', 'num' => true]],
            $rows,
            ['', 'Produtos', '', Painel::mt($order->items_subtotal_minor)],
            'Este pedido não tem itens.',
        );
    }

    /**
     * O que o cliente paga e a quem: produtos à loja, entrega ao entregador.
     * Com $platform mostra também a repartição da Yafika (comissão, parte da entrega).
     */
    public static function values(Order $order, bool $platform): HtmlString
    {
        $direct = $order->isDirectPayment();

        $rows = [
            ['Produtos', $direct ? 'Loja' : 'Yafika, que repassa à loja', Painel::mt($order->items_subtotal_minor)],
            ['Entrega', $direct ? 'Entregador, em numerário' : 'Yafika, que repassa ao entregador', Painel::mt($order->delivery_fee_minor)],
        ];

        $table = HtmlTable::render(
            [['label' => 'O cliente paga'], ['label' => 'A quem'], ['label' => 'Valor', 'num' => true]],
            $rows,
            ['Total do pedido', '', Painel::mt($order->total_minor)],
        );

        if (! $platform) {
            return $table;
        }

        $split = HtmlTable::render(
            [['label' => 'Repartição'], ['label' => 'Valor', 'num' => true]],
            [
                ['Comissão da Yafika'.($order->commission_bps !== null ? ' ('.Painel::pct($order->commission_bps).')' : ''), Painel::mt((int) $order->commission_minor)],
                ['Fica com a loja', Painel::mt((int) $order->store_amount_minor)],
                ['Fica com o entregador', Painel::mt($order->courier_amount_minor)],
                ['Fica com a Yafika (entrega)', Painel::mt($order->delivery_fee_minor - $order->courier_amount_minor)],
            ],
        );

        return new HtmlString($table->toHtml().'<div style="height:.75rem"></div>'.$split->toHtml());
    }

    /**
     * Vista da loja: só os produtos. O dono vê ainda a comissão e o líquido; o pessoal não.
     * A entrega nunca entra: é do entregador.
     */
    public static function storeMoney(Order $order, bool $owner): HtmlString
    {
        $rows = [['Produtos', Painel::mt($order->items_subtotal_minor)]];
        $footer = ['Valor dos produtos', Painel::mt($order->items_subtotal_minor)];

        if ($owner) {
            $rows[] = ['Comissão da Yafika'.($order->commission_bps !== null ? ' ('.Painel::pct($order->commission_bps).')' : ''), '− '.Painel::mt((int) $order->commission_minor)];
            $footer = ['Fica consigo', Painel::mt((int) $order->store_amount_minor)];
        }

        return HtmlTable::render([['label' => 'Item'], ['label' => 'Valor', 'num' => true]], $rows, $footer);
    }
}
