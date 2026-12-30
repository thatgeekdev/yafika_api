<x-filament-panels::page>
    @php($s = $this->summary)

    <div class="yf-stack">
        <div class="yf-grid">
            <div class="yf-tile">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-receipt-percent" /></span>
                <div class="yf-tile__label">Comissão devida (total)</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt($s['due']) }}</div>
            </div>
            <div class="yf-tile yf-tile--ok">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-check-badge" /></span>
                <div class="yf-tile__label">Já pagou</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt($s['received']) }}</div>
            </div>
            <div class="yf-tile yf-tile--bad">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span>
                <div class="yf-tile__label">Falta pagar</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt(max(0, $s['balance'])) }}</div>
            </div>
        </div>

        {{ $this->table }}

        <section class="yf-section">
            <h3 class="yf-heading"><x-filament::icon icon="heroicon-o-shopping-bag" />Pedidos que geraram comissão (últimos {{ $this->orders->count() }})</h3>

            @if ($this->orders->isEmpty())
                <div class="yf-empty">Ainda não há pedidos de pagamento directo concluídos.</div>
            @else
                <div class="yf-table-wrap">
                    <table class="yf-table">
                        <thead><tr><th>Pedido</th><th>Entregue em</th><th class="num">Produtos</th><th class="num">Comissão</th></tr></thead>
                        <tbody>
                            @foreach ($this->orders as $order)
                                <tr>
                                    <td class="yf-strong">{{ $order->number }}</td>
                                    <td>{{ $order->completed_at?->setTimezone('Africa/Maputo')->format('d/m/Y') ?? '—' }}</td>
                                    <td class="num">{{ \App\Filament\Support\Painel::mt($order->items_subtotal_minor) }}</td>
                                    <td class="num yf-strong">{{ \App\Filament\Support\Painel::mt((int) $order->commission_minor) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
