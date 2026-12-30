@php
    use App\Filament\Support\Painel;
    use App\Models\CommissionPayment;
@endphp

<div class="yf-stack">
    <section class="yf-section">
        <h3 class="yf-heading"><x-filament::icon icon="heroicon-o-shopping-bag" />Pedidos que geraram comissão (últimos {{ $orders->count() }})</h3>

        @if ($orders->isEmpty())
            <div class="yf-empty">Ainda sem pedidos concluídos.</div>
        @else
            <div class="yf-table-wrap">
                <table class="yf-table">
                    <thead><tr><th>Pedido</th><th>Entregue em</th><th class="num">Produtos</th><th class="num">Comissão</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="yf-strong">{{ $order->number }}</td>
                                <td>{{ $order->completed_at?->setTimezone('Africa/Maputo')->format('d/m/Y') ?? '—' }}</td>
                                <td class="num">{{ Painel::mt($order->items_subtotal_minor) }}</td>
                                <td class="num yf-strong">{{ Painel::mt((int) $order->commission_minor) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="yf-section">
        <h3 class="yf-heading"><x-filament::icon icon="heroicon-o-banknotes" />Recebimentos e estornos</h3>

        @if ($payments->isEmpty())
            <div class="yf-empty">A loja ainda não pagou nada.</div>
        @else
            <div class="yf-table-wrap">
                <table class="yf-table">
                    <thead><tr><th>Data</th><th>Forma</th><th>Referência</th><th>Tipo</th><th>Nota</th><th class="num">Valor</th></tr></thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td>{{ $payment->paid_at->setTimezone('Africa/Maputo')->format('d/m/Y H:i') }}</td>
                                <td>{{ CommissionPayment::METHODS[$payment->method] ?? $payment->method }}</td>
                                <td>{{ $payment->reference ?: '—' }}</td>
                                <td>
                                    @if ($payment->kind === 'reversal')
                                        <span class="yf-badge yf-badge--warn">Estorno</span>
                                    @else
                                        <span class="yf-badge yf-badge--ok">Recebimento</span>
                                    @endif
                                </td>
                                <td>{{ $payment->note ?: '—' }}</td>
                                <td class="num yf-strong {{ $payment->kind === 'reversal' ? 'yf-bad' : 'yf-ok' }}">{{ $payment->kind === 'reversal' ? '-' : '' }}{{ Painel::mt($payment->amount_minor) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
