@php($t = $this->table())

<x-filament-widgets::widget>
    <x-filament::section :icon="$this->icon()" icon-color="primary" :heading="$t['heading']" :description="$t['description']">
        {{ $t['html'] }}
    </x-filament::section>
</x-filament-widgets::widget>
