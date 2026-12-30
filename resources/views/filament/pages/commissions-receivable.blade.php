<x-filament-panels::page>
    @php($t = $this->totals)

    <div class="yf-stack">
        <div class="yf-grid">
            <div class="yf-tile">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-receipt-percent" /></span>
                <div class="yf-tile__label">Comissão devida no período</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt($t['due_minor']) }}</div>
            </div>
            <div class="yf-tile yf-tile--ok">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-check-badge" /></span>
                <div class="yf-tile__label">Recebido no período</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt($t['received_minor']) }}</div>
            </div>
            <div class="yf-tile yf-tile--bad">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span>
                <div class="yf-tile__label">Saldo em aberto (de sempre)</div>
                <div class="yf-tile__value">{{ \App\Filament\Support\Painel::mt(max(0, $t['balance_minor'])) }}</div>
            </div>
            <div class="yf-tile">
                <span class="yf-tile__icon"><x-filament::icon icon="heroicon-o-building-storefront" /></span>
                <div class="yf-tile__label">Lojas com saldo em aberto</div>
                <div class="yf-tile__value">{{ $t['stores_owing'] }}</div>
            </div>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
