<x-filament-panels::page>
    <div wire:poll.10s class="space-y-8">
        @php($board = $this->board)

        <section class="space-y-3">
            <h2 class="text-base font-semibold">Por atribuir ({{ count($board['waiting']) }})</h2>

            @forelse ($board['waiting'] as $row)
                <div class="rounded-xl p-4 ring-1 {{ $row['late'] ? 'ring-danger-500' : 'ring-gray-200 dark:ring-white/10' }} space-y-3" wire:key="w-{{ $row['id'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold">Pedido {{ $row['number'] }} · {{ $row['store'] }}</p>
                        <p class="text-sm {{ $row['late'] ? 'text-danger-600 font-semibold' : 'text-gray-500' }}">à espera há {{ $row['waiting'] }}</p>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        Destino: {{ $row['neighborhood'] }} ({{ $row['reference'] }}) · {{ $row['distance_km'] }} km · {{ $row['payment'] }}
                    </p>

                    @if (count($row['options']) === 0)
                        <p class="text-sm text-warning-600">Nenhum entregador livre e online neste momento.</p>
                    @else
                        <div class="flex flex-wrap items-center gap-2">
                            <select wire:model="choice.{{ $row['id'] }}" class="fi-select-input rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-white/10">
                                <option value="">Escolher entregador…</option>
                                @foreach ($row['options'] as $option)
                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            <x-filament::button size="sm" wire:click="offer({{ $row['id'] }})">Oferecer entrega</x-filament::button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm text-gray-500">Não há entregas por atribuir.</p>
            @endforelse
        </section>

        <section class="space-y-3">
            <h2 class="text-base font-semibold">Oferta enviada, à espera de resposta ({{ count($board['offered']) }})</h2>

            @forelse ($board['offered'] as $row)
                <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10 text-sm" wire:key="o-{{ $row['id'] }}">
                    Pedido {{ $row['number'] }} · {{ $row['store'] }} → oferecida a <strong>{{ $row['courier'] }}</strong>
                    @if ($row['expires']) (expira às {{ $row['expires'] }}) @endif
                </div>
            @empty
                <p class="text-sm text-gray-500">Nenhuma oferta pendente.</p>
            @endforelse
        </section>

        <section class="space-y-3">
            <h2 class="text-base font-semibold">Entregadores livres e online ({{ count($board['couriers']) }})</h2>

            @forelse ($board['couriers'] as $courier)
                <p class="text-sm">{{ $courier['name'] }} · posição vista {{ $courier['seen'] }}</p>
            @empty
                <p class="text-sm text-gray-500">Ninguém livre de momento.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
