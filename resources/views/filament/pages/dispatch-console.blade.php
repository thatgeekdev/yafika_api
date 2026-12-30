@php
    $board = $this->board;
    $s = $board['summary'];
    $tone = [
        'ok' => ['card' => '', 'text' => 'yf-muted', 'label' => 'No prazo'],
        'warn' => ['card' => 'yf-card--warn', 'text' => 'yf-warn', 'label' => 'A ficar tarde'],
        'late' => ['card' => 'yf-card--late', 'text' => 'yf-bad', 'label' => 'Atrasada'],
    ];
    $dot = ['store' => '#780E22', 'destination' => '#E9B44C', 'courier' => '#3FAE62', 'blocked' => '#9CA3AF'];
@endphp

<x-filament-panels::page>
    <div wire:poll.10s class="yf-stack">
        {{-- Resumo --}}
        <div class="yf-grid">
            @foreach ([
                ['Por atribuir', $s['waiting'], $s['late'] > 0 ? $s['late'].' atrasadas' : 'Nenhuma atrasada', $s['late'] > 0 ? 'bad' : ($s['waiting'] > 0 ? 'warn' : 'ok'), 'heroicon-o-map-pin'],
                ['Ofertas pendentes', $s['offered'], 'À espera de resposta', '', 'heroicon-o-paper-airplane'],
                ['Em curso', $s['active'], 'Já com entregador', '', 'heroicon-o-truck'],
                ['Entregadores livres', $s['free'], 'Online e sem entrega', $s['free'] === 0 && $s['waiting'] > 0 ? 'bad' : '', 'heroicon-o-user-group'],
                ['Entregadores ocupados', $s['busy'], 'Com entrega ou oferta', '', 'heroicon-o-clock'],
            ] as [$label, $value, $hint, $mood, $icon])
                <div class="yf-tile {{ $mood !== '' ? 'yf-tile--'.$mood : '' }}">
                    <span class="yf-tile__icon"><x-filament::icon :icon="$icon" /></span>
                    <div class="yf-tile__label">{{ $label }}</div>
                    <div class="yf-tile__value">{{ $value }}</div>
                    <div class="yf-tile__hint">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        {{-- Por atribuir --}}
        <section class="yf-section">
            <h2 class="yf-heading"><x-filament::icon icon="heroicon-o-map-pin" />Por atribuir ({{ count($board['waiting']) }})</h2>

            @forelse ($board['waiting'] as $row)
                @php($t = $tone[$row['urgency']])
                <div class="yf-card {{ $t['card'] }}" wire:key="w-{{ $row['id'] }}">
                    <div class="yf-card__bar"></div>
                    <div class="yf-card__body">
                        <div class="yf-card__head">
                            <span class="yf-strong">Pedido {{ $row['number'] }} · {{ $row['store'] }}</span>
                            <span class="yf-strong {{ $t['text'] }}">{{ $t['label'] }} · à espera há {{ $row['waiting'] }}</span>
                        </div>

                        <div class="yf-split">
                            <div class="yf-section">
                                <div class="yf-badges">
                                    <span class="yf-badge {{ $row['ready'] ? 'yf-badge--ok' : '' }}">{{ $row['order_status'] }}</span>
                                    <span class="yf-badge {{ $row['is_cash'] ? 'yf-badge--warn' : '' }}">{{ $row['payment'] }}@if ($row['is_cash']) · cobrar {{ $row['total'] }}@endif</span>
                                    <span class="yf-badge">{{ $row['distance_km'] }} km</span>
                                    <span class="yf-badge">Ganho do entregador {{ $row['courier_fee'] }}</span>
                                </div>

                                <dl class="yf-facts">
                                    <dt>Levantar</dt><dd>{{ $row['store_address'] }}</dd>
                                    <dt>Entregar</dt><dd>{{ $row['neighborhood'] }} ({{ $row['reference'] }})</dd>
                                </dl>

                                @if (count($row['options']) === 0)
                                    <div class="yf-empty yf-warn">Nenhum entregador livre e online neste momento.</div>
                                @else
                                    <div class="yf-tile__label">Mais próximos da loja</div>
                                    <div class="yf-options">
                                        @foreach (array_slice($row['options'], 0, 4) as $i => $o)
                                            <div class="yf-option {{ $o['blocked'] ? 'yf-option--blocked' : '' }}" wire:key="o-{{ $row['id'] }}-{{ $o['id'] }}">
                                                <div>
                                                    <div class="yf-option__name">{{ $i === 0 && ! $o['blocked'] ? '★ ' : '' }}{{ $o['name'] }}</div>
                                                    <div class="yf-option__meta">{{ $o['km'] !== null ? $o['km'].' km' : 'sem posição' }} · ★ {{ $o['rating'] }} · {{ $o['deliveries_today'] }} hoje</div>
                                                    @if ($o['blocked'])
                                                        <div class="yf-option__meta yf-bad yf-strong">Limite de numerário atingido ({{ $o['cash_held'] }})</div>
                                                    @elseif ($o['near_limit'] && $row['is_cash'])
                                                        <div class="yf-option__meta yf-warn yf-strong">Perto do limite ({{ $o['cash_held'] }})</div>
                                                    @endif
                                                </div>
                                                <x-filament::button size="xs" :disabled="$o['blocked']" wire:click="offerTo({{ $row['id'] }}, {{ $o['id'] }})">Oferecer</x-filament::button>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if (count($row['options']) > 4)
                                        <div class="yf-badges">
                                            <select wire:model="choice.{{ $row['id'] }}" class="fi-select-input" style="padding:.35rem .6rem;border:1px solid var(--yf-border);border-radius:.5rem;background:transparent;color:inherit">
                                                <option value="">Outro entregador…</option>
                                                @foreach (array_slice($row['options'], 4) as $option)
                                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                                @endforeach
                                            </select>
                                            <x-filament::button size="sm" color="gray" wire:click="offer({{ $row['id'] }})">Oferecer entrega</x-filament::button>
                                        </div>
                                    @endif
                                @endif
                            </div>

                            {{-- Esquema simples --}}
                            <div>
                                @if ($row['map'])
                                    <svg viewBox="0 0 100 100" class="yf-map" role="img" aria-label="Posições relativas da loja, do cliente e dos entregadores">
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
                                    <div class="yf-legend">
                                        <span><i class="yf-dot" style="background:{{ $dot['store'] }};border-radius:2px"></i>Loja</span>
                                        <span><i class="yf-dot" style="background:{{ $dot['destination'] }};border-radius:2px"></i>Cliente</span>
                                        <span><i class="yf-dot" style="background:{{ $dot['courier'] }}"></i>Entregador</span>
                                    </div>
                                    <div class="yf-legend">Esquema sem mapa de ruas · largura ≈ {{ $row['map']['scale_km'] }} km</div>
                                @else
                                    <div class="yf-empty">Sem coordenadas da loja: o esquema não pode ser desenhado.</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="yf-empty">Não há entregas por atribuir.</div>
            @endforelse
        </section>

        {{-- Ofertas --}}
        <section class="yf-section">
            <h2 class="yf-heading"><x-filament::icon icon="heroicon-o-paper-airplane" />Oferta enviada, à espera de resposta ({{ count($board['offered']) }})</h2>

            @if (count($board['offered']) === 0)
                <div class="yf-empty">Nenhuma oferta pendente.</div>
            @else
                <div class="yf-table-wrap">
                    <table class="yf-table">
                        <thead><tr><th>Pedido</th><th>Loja</th><th>Bairro</th><th>Oferecida a</th><th class="num">Expira</th></tr></thead>
                        <tbody>
                            @foreach ($board['offered'] as $row)
                                <tr wire:key="of-{{ $row['id'] }}">
                                    <td class="yf-strong">{{ $row['number'] }}</td>
                                    <td>{{ $row['store'] }}</td>
                                    <td>{{ $row['neighborhood'] }}</td>
                                    <td>{{ $row['courier'] }}</td>
                                    <td class="num">@if ($row['expires']){{ $row['expires'] }} ({{ $row['seconds_left'] }} s)@else — @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Em curso --}}
        <section class="yf-section">
            <h2 class="yf-heading"><x-filament::icon icon="heroicon-o-truck" />Em curso ({{ count($board['active']) }})</h2>

            @if (count($board['active']) === 0)
                <div class="yf-empty">Nenhuma entrega em curso.</div>
            @else
                <div class="yf-table-wrap">
                    <table class="yf-table">
                        <thead><tr><th>Pedido</th><th>Loja → bairro</th><th>Entregador</th><th>Pagamento</th><th class="num">Há</th><th style="min-width:180px">Fase</th></tr></thead>
                        <tbody>
                            @foreach ($board['active'] as $row)
                                <tr wire:key="a-{{ $row['id'] }}">
                                    <td class="yf-strong">{{ $row['number'] }}</td>
                                    <td>{{ $row['store'] }} → {{ $row['neighborhood'] }}</td>
                                    <td>{{ $row['courier'] }}</td>
                                    <td>{{ $row['payment'] }}</td>
                                    <td class="num">{{ $row['since'] }}</td>
                                    <td>
                                        <div class="yf-steps">
                                            @for ($i = 1; $i <= $row['steps']; $i++)
                                                <i class="{{ $i <= $row['step'] ? 'on' : '' }}"></i>
                                            @endfor
                                        </div>
                                        <div class="yf-sub" style="margin-top:.3rem">{{ $row['stage'] }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Entregadores livres --}}
        <section class="yf-section">
            <h2 class="yf-heading"><x-filament::icon icon="heroicon-o-user-group" />Entregadores livres e online ({{ count($board['couriers']) }})</h2>

            @if (count($board['couriers']) === 0)
                <div class="yf-empty">Ninguém livre de momento.</div>
            @else
                <div class="yf-table-wrap">
                    <table class="yf-table">
                        <thead><tr><th>Entregador</th><th class="num">Avaliação</th><th class="num">Entregas hoje</th><th class="num">Numerário em mãos</th><th>Posição vista</th></tr></thead>
                        <tbody>
                            @foreach ($board['couriers'] as $courier)
                                <tr wire:key="c-{{ $courier['id'] }}">
                                    <td class="yf-strong">{{ $courier['name'] }}</td>
                                    <td class="num">★ {{ $courier['rating'] }}</td>
                                    <td class="num">{{ $courier['deliveries_today'] }}</td>
                                    <td class="num">{{ $courier['cash_held'] }}@if ($courier['near_limit']) <span class="yf-badge yf-badge--warn">perto do limite</span>@endif</td>
                                    <td>{{ $courier['seen'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
