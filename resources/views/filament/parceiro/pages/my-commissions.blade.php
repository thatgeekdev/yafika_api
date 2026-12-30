<x-filament-panels::page>
    @php($s = $this->summary)

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
            <p class="text-sm text-gray-500">Comissão devida (total)</p>
            <p class="text-2xl font-bold">{{ \App\Filament\Support\Painel::mt($s['due']) }}</p>
        </div>
        <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
            <p class="text-sm text-gray-500">Já pagou</p>
            <p class="text-2xl font-bold text-success-600">{{ \App\Filament\Support\Painel::mt($s['received']) }}</p>
        </div>
        <div class="rounded-xl p-4 ring-1 ring-danger-500/60">
            <p class="text-sm text-gray-500">Falta pagar</p>
            <p class="text-2xl font-bold text-danger-600">{{ \App\Filament\Support\Painel::mt(max(0, $s['balance'])) }}</p>
        </div>
    </div>

    {{ $this->table }}

    <section class="space-y-2">
        <h3 class="text-base font-semibold">Pedidos que geraram comissão (últimos {{ $this->orders->count() }})</h3>
        @forelse ($this->orders as $order)
            <div class="flex flex-wrap justify-between gap-2 rounded-lg px-3 py-2 text-sm ring-1 ring-gray-200 dark:ring-white/10">
                <span>{{ $order->number }} · {{ $order->completed_at?->setTimezone('Africa/Maputo')->format('d/m/Y') }}</span>
                <span>produtos {{ \App\Filament\Support\Painel::mt($order->items_subtotal_minor) }} · comissão <strong>{{ \App\Filament\Support\Painel::mt($order->commission_minor) }}</strong></span>
            </div>
        @empty
            <p class="text-sm text-gray-500">Ainda não há pedidos de pagamento directo concluídos.</p>
        @endforelse
    </section>
</x-filament-panels::page>
