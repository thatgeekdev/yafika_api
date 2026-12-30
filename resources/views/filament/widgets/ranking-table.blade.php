@php($t = $this->table())

<x-filament-widgets::widget>
    <x-filament::section :heading="$t['heading']">
        @if (count($t['rows']) === 0)
            <p class="text-sm text-gray-500">{{ $t['empty'] }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-white/10">
                            @foreach ($t['columns'] as $i => $column)
                                <th class="px-3 py-2 font-semibold {{ $i === 0 ? 'text-start' : 'text-end' }}">{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($t['rows'] as $row)
                            <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                                @foreach ($row as $i => $cell)
                                    <td class="px-3 py-2 {{ $i === 0 ? 'text-start font-medium' : 'text-end tabular-nums' }}">{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
