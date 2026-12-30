<div class="space-y-6 text-sm">
    <section class="space-y-2">
        <h3 class="font-semibold">Pedidos que geraram comissão (últimos {{ $orders->count() }})</h3>
        @forelse ($orders as $order)
            <div class="flex justify-between gap-3 rounded-lg px-3 py-2 ring-1 ring-gray-200 dark:ring-white/10">
                <span>{{ $order->number }} · {{ $order->completed_at?->setTimezone('Africa/Maputo')->format('d/m/Y') }}</span>
                <span>produtos {{ \App\Filament\Support\Painel::mt($order->items_subtotal_minor) }} · comissão <strong>{{ \App\Filament\Support\Painel::mt($order->commission_minor) }}</strong></span>
            </div>
        @empty
            <p class="text-gray-500">Ainda sem pedidos concluídos.</p>
        @endforelse
    </section>

    <section class="space-y-2">
        <h3 class="font-semibold">Recebimentos e estornos</h3>
        @forelse ($payments as $payment)
            <div class="flex justify-between gap-3 rounded-lg px-3 py-2 ring-1 ring-gray-200 dark:ring-white/10">
                <span>
                    {{ $payment->paid_at->setTimezone('Africa/Maputo')->format('d/m/Y H:i') }}
                    · {{ \App\Models\CommissionPayment::METHODS[$payment->method] ?? $payment->method }}
                    @if ($payment->reference) · {{ $payment->reference }} @endif
                    @if ($payment->kind === 'reversal') · <em class="text-warning-600">estorno</em> @endif
                </span>
                <strong class="{{ $payment->kind === 'reversal' ? 'text-danger-600' : 'text-success-600' }}">
                    {{ $payment->kind === 'reversal' ? '-' : '' }}{{ \App\Filament\Support\Painel::mt($payment->amount_minor) }}
                </strong>
            </div>
            @if ($payment->note)
                <p class="px-3 text-xs text-gray-500">{{ $payment->note }}</p>
            @endif
        @empty
            <p class="text-gray-500">A loja ainda não pagou nada.</p>
        @endforelse
    </section>
</div>
