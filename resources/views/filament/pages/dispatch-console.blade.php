@php
    $board = $this->board;
    $s = $board['summary'];
    $tone = [
        'ok' => ['ring' => 'ring-gray-200 dark:ring-white/10', 'bar' => 'bg-success-500', 'text' => 'text-gray-500', 'label' => 'No prazo'],
        'warn' => ['ring' => 'ring-warning-500', 'bar' => 'bg-warning-500', 'text' => 'text-warning-600', 'label' => 'A ficar tarde'],
        'late' => ['ring' => 'ring-danger-500', 'bar' => 'bg-danger-500', 'text' => 'text-danger-600', 'label' => 'Atrasada'],
    ];
    $dot = ['store' => '#780E22', 'destination' => '#E9B44C', 'courier' => '#3FAE62', 'blocked' => '#9CA3AF'];
@endphp

<x-filament-panels::page>
    <div wire:poll.10s class="space-y-8">
        {{-- Resumo --}}
        <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
            @foreach ([
                ['Por atribuir', $s['waiting'], $s['late'] > 0 ? $s['late'].' atrasadas' : 'Nenhuma atrasada', $s['late'] > 0 ? 'text-danger-600' : ($s['waiting'] > 0 ? 'text-warning-600' : 'text-success-600')],
                ['Ofertas pendentes', $s['offered'], 'À espera de resposta', 'text-gray-500'],
                ['Em curso', $s['active'], 'Já com entregador', 'text-gray-500'],
                ['Entregadores livres', $s['free'], 'Online e sem entrega', $s['free'] === 0 && $s['waiting'] > 0 ? 'text-danger-600' : 'text-gray-500'],
                ['Entregadores ocupados', $s['busy'], 'Com entrega ou oferta', 'text-gray-500'],
            ] as [$label, $value, $hint, $color])
                <div class="rounded-xl p-4 ring-1 ring-gray-200 dark:ring-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">{{ $value }}</p>
                    <p class="mt-1 text-xs {{ $color }}">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        {{-- Por atribuir --}}
        <section class="space-y-3">
            <h2 class="text-base font-semibold">Por atribuir ({{ count($board['waiting']) }})</h2>

            @forelse ($board['waiting'] as $row)
                @php($t = $tone[$row['urgency']])
                <div class="overflow-hidden rounded-xl ring-1 {{ $t['ring'] }}" wire:key="w-{{ $row['id'] }}">
                    <div class="h-1.5 {{ $t['bar'] }}"></div>
                    <div class="grid gap-4 p-4 lg:grid-cols-[1fr_260px]">
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-semibold">Pedido {{ $row['number'] }} · {{ $row['store'] }}</p>
                                <p class="text-sm font-semibold {{ $t['text'] }}">{{ $t['label'] }} · à espera há {{ $row['waiting'] }}</p>
                            </div>

                            <div class="flex flex-wrap gap-2 text-xs">
                                <span class="rounded-full px-2 py-1 {{ $row['ready'] ? 'bg-success-50 text-success-700 dark:bg-success-500/10' : 'bg-gray-100 text-gray-600 dark:bg-white/5' }}">{{ $row['order_status'] }}</span>
                                <span class="rounded-full px-2 py-1 {{ $row['is_cash'] ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/10' : 'bg-gray-100 text-gray-600 dark:bg-white/5' }}">{{ $row['payment'] }}@if ($row['is_cash']) · cobrar {{ $row['total'] }}@endif</span>
                                <span class="rounded-full bg-gray-100 px-2 py-1 text-gray-600 dark:bg-white/5">{{ $row['distance_km'] }} km</span>
                                <span class="rounded-full bg-gray-100 px-2 py-1 text-gray-600 dark:bg-white/5">Ganho do entregador {{ $row['courier_fee'] }}</span>
                            </div>

                            <p class="text-sm text-gray-600 dark:text-gray-300">
                                <span class="font-medium">Levantar:</span> {{ $row['store_address'] }}<br>
                                <span class="font-medium">Entregar:</span> {{ $row['neighborhood'] }} ({{ $row['reference'] }})
                            </p>

                            @if (count($row['options']) === 0)
                                <p class="rounded-lg bg-warning-50 p-3 text-sm text-warning-700 dark:bg-warning-500/10">Nenhum entregador livre e online neste momento.</p>
                            @else
                                <div class="space-y-2">
                                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Mais próximos da loja</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        @foreach (array_slice($row['options'], 0, 4) as $i => $o)
                                            <div class="flex items-center justify-between gap-2 rounded-lg p-2 ring-1 ring-gray-200 dark:ring-white/10" wire:key="o-{{ $row['id'] }}-{{ $o['id'] }}">
                                                <div class="min-w-0 text-sm">
                                                    <p class="truncate font-medium">{{ $i === 0 && ! $o['blocked'] ? '★ ' : '' }}{{ $o['name'] }}</p>
                                                    <p class="text-xs text-gray-500">
                                                        {{ $o['km'] !== null ? $o['km'].' km' : 'sem posição' }} · ★ {{ $o['rating'] }} · {{ $o['deliveries_today'] }} hoje
                                                    </p>
                                                    @if ($o['blocked'])
                                                        <p class="text-xs font-medium text-danger-600">Limite de numerário atingido ({{ $o['cash_held'] }})</p>
                                                    @elseif ($o['near_limit'] && $row['is_cash'])
                                                        <p class="text-xs font-medium text-warning-600">Perto do limite ({{ $o['cash_held'] }})</p>
                                                    @endif
                                                </div>
                                                <x-filament::button size="xs" :disabled="$o['blocked']" wire:click="offerTo({{ $row['id'] }}, {{ $o['id'] }})">Oferecer</x-filament::button>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if (count($row['options']) > 4)
                                        <div class="flex flex-wrap items-center gap-2">
                                            <select wire:model="choice.{{ $row['id'] }}" class="fi-select-input rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-white/10">
                                                <option value="">Outro entregador…</option>
                                                @foreach (array_slice($row['options'], 4) as $option)
                                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                                @endforeach
                                            </select>
                                            <x-filament::button size="sm" color="gray" wire:click="offer({{ $row['id'] }})">Oferecer entrega</x-filament::button>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>

                        {{-- Mapa simples --}}
                        <div>
                            @if ($row['map'])
                                <svg viewBox="0 0 100 100" class="w-full rounded-lg bg-gray-50 ring-1 ring-gray-200 dark:bg-white/5 dark:ring-white/10" role="img" aria-label="Posições relativas da loja, do cliente e dos entregadores">
                                    @php($p = $row['map']['points'])
                                    <line x1="{{ $p[0]['x'] }}" y1="{{ $p[0]['y'] }}" x2="{{ $p[1]['x'] }}" y2="{{ $p[1]['y'] }}" stroke="#9CA3AF" stroke-width="0.8" stroke-dasharray="2 2" />
                                    @foreach ($p as $point)
                                        @if ($point['type'] === 'store')
                                            <rect x="{{ $point['x'] - 3.5 }}" y="{{ $point['y'] - 3.5 }}" width="7" height="7" rx="1.5" fill="{{ $dot['store'] }}" />
                                        @elseif ($point['type'] === 'destination')
                                            <polygon points="{{ $point['x'] }},{{ $point['y'] - 4.5 }} {{ $point['x'] + 4 }},{{ $point['y'] + 3 }} {{ $point['x'] - 4 }},{{ $point['y'] + 3 }}" fill="{{ $dot['destination'] }}" />
                                        @else
                                            <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" fill="{{ $dot[$point['type']] }}" />
                                            <text x="{{ $point['x'] }}" y="{{ $point['y'] + 1.4 }}" text-anchor="middle" font-size="4" font-weight="700" fill="#fff">{{ $point['label'] }}</text>
                                        @endif
                                    @endforeach
                                </svg>
                                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500">
                                    <span><span class="inline-block h-2 w-2 rounded-sm" style="background:{{ $dot['store'] }}"></span> Loja</span>
                                    <span><span class="inline-block h-2 w-2" style="background:{{ $dot['destination'] }}"></span> Cliente</span>
                                    <span><span class="inline-block h-2 w-2 rounded-full" style="background:{{ $dot['courier'] }}"></span> Entregador</span>
                                </div>
                                <p class="text-xs text-gray-400">Esquema sem mapa de ruas · largura ≈ {{ $row['map']['scale_km'] }} km</p>
                            @else
                                <p class="rounded-lg bg-gray-50 p-3 text-xs text-gray-500 dark:bg-white/5">Sem coordenadas da loja: o esquema não pode ser desenhado.</p>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <p class="rounded-xl p-4 text-sm text-gray-500 ring-1 ring-gray-200 dark:ring-white/10">Não há entregas por atribuir. 👌</p>
            @endforelse
        </section>

        {{-- Ofertas --}}
        <section class="space-y-3">
            <h2 class="text-base font-semibold">Oferta enviada, à espera de resposta ({{ count($board['offered']) }})</h2>

            @forelse ($board['offered'] as $row)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl p-4 text-sm ring-1 ring-gray-200 dark:ring-white/10" wire:key="of-{{ $row['id'] }}">
                    <span>Pedido {{ $row['number'] }} · {{ $row['store'] }} → {{ $row['neighborhood'] }}</span>
                    <span>oferecida a <strong>{{ $row['courier'] }}</strong>@if ($row['expires']) · expira às {{ $row['expires'] }} ({{ $row['seconds_left'] }} s)@endif</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">Nenhuma oferta pendente.</p>
            @endforelse
        </section>

        {{-- Em curso --}}
        <section class="space-y-3">
            <h2 class="text-base font-semibold">Em curso ({{ count($board['active']) }})</h2>

            @forelse ($board['active'] as $row)
                <div class="space-y-2 rounded-xl p-4 text-sm ring-1 ring-gray-200 dark:ring-white/10" wire:key="a-{{ $row['id'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-medium">Pedido {{ $row['number'] }} · {{ $row['store'] }} → {{ $row['neighborhood'] }}</span>
                        <span><strong>{{ $row['courier'] }}</strong> · {{ $row['payment'] }} · há {{ $row['since'] }}</span>
                    </div>
                    <div class="flex items-center gap-1">
                        @for ($i = 1; $i <= $row['steps']; $i++)
                            <div class="h-1.5 flex-1 rounded-full {{ $i <= $row['step'] ? 'bg-success-500' : 'bg-gray-200 dark:bg-white/10' }}"></div>
                        @endfor
                    </div>
                    <p class="text-xs text-gray-500">{{ $row['stage'] }}</p>
                </div>
            @empty
                <p class="text-sm text-gray-500">Nenhuma entrega em curso.</p>
            @endforelse
        </section>

        {{-- Entregadores livres --}}
        <section class="space-y-3">
            <h2 class="text-base font-semibold">Entregadores livres e online ({{ count($board['couriers']) }})</h2>

            @forelse ($board['couriers'] as $courier)
                <p class="text-sm" wire:key="c-{{ $courier['id'] }}">
                    <strong>{{ $courier['name'] }}</strong> · ★ {{ $courier['rating'] }} · {{ $courier['deliveries_today'] }} hoje · numerário {{ $courier['cash_held'] }}@if ($courier['near_limit']) <span class="text-warning-600">(perto do limite)</span>@endif · posição vista {{ $courier['seen'] }}
                </p>
            @empty
                <p class="text-sm text-gray-500">Ninguém livre de momento.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
