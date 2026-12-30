<x-filament-panels::page>
    @php($t = $this->totals)

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
            <p class="text-sm text-gray-500">Comissão devida no período</p>
            <p class="text-2xl font-bold">{{ \App\Filament\Support\Painel::mt($t['due_minor']) }}</p>
        </div>
        <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
            <p class="text-sm text-gray-500">Recebido no período</p>
            <p class="text-2xl font-bold text-success-600">{{ \App\Filament\Support\Painel::mt($t['received_minor']) }}</p>
        </div>
        <div class="rounded-xl p-4 ring-1 ring-danger-500/60">
            <p class="text-sm text-gray-500">Saldo em aberto (de sempre)</p>
            <p class="text-2xl font-bold text-danger-600">{{ \App\Filament\Support\Painel::mt(max(0, $t['balance_minor'])) }}</p>
        </div>
        <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
            <p class="text-sm text-gray-500">Lojas com saldo em aberto</p>
            <p class="text-2xl font-bold">{{ $t['stores_owing'] }}</p>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
