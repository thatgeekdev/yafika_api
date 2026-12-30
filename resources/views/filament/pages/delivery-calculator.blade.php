<x-filament-panels::page>
    <div class="yf-stack">
        <form wire:submit="calculate" class="yf-stack">
            {{ $this->form }}

            <div>
                <x-filament::button type="submit">
                    Calcular
                </x-filament::button>
            </div>
        </form>

        @if ($result !== null)
            <div class="yf-tile {{ $result['ok'] ? 'yf-tile--ok' : 'yf-tile--bad' }}">
                @foreach ($result['lines'] as $line)
                    <div class="{{ $loop->first ? 'yf-strong' : 'yf-muted' }}" style="font-size:.9rem">{{ $line }}</div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
