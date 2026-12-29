<x-filament-panels::page>
    <form wire:submit="calculate" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">
            Calcular
        </x-filament::button>
    </form>

    @if ($result !== null)
        <div class="rounded-xl p-4 ring-1 {{ $result['ok'] ? 'ring-success-500 bg-success-50 dark:bg-success-950' : 'ring-danger-500 bg-danger-50 dark:bg-danger-950' }}">
            @foreach ($result['lines'] as $line)
                <p class="text-sm {{ $loop->first ? 'font-semibold' : '' }}">{{ $line }}</p>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
