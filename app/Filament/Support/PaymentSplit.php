<?php

namespace App\Filament\Support;

use App\Enums\PaymentPartKind;
use App\Enums\PaymentPartStatus;
use App\Models\Order;
use App\Models\PaymentPart;
use App\Services\DirectPayments\ReceiptService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;

/**
 * Bloco "Pagamentos" de um pedido directo, para o painel da Yafika e o da loja:
 * o que se paga a quem, em que estado, e os comprovativos para abrir ou imprimir.
 */
class PaymentSplit
{
    public static function section(): Section
    {
        return Section::make('Pagamentos')
            ->description('Os produtos pagam-se à loja; a entrega paga-se ao entregador. Cada parte tem o seu comprovativo.')
            ->visible(fn (Order $record): bool => $record->isDirectPayment())
            ->schema([
                TextEntry::make('payment_split')->hiddenLabel()->html()->state(fn (Order $record): HtmlString => self::render($record)),
            ]);
    }

    public static function render(Order $order): HtmlString
    {
        $parts = $order->paymentParts()->with('receipt')->get();
        $receipts = app(ReceiptService::class);

        $rows = $parts->map(function (PaymentPart $p) use ($receipts): string {
            $title = $p->kind === PaymentPartKind::Products ? 'Produtos, pagos à loja (M-Pesa)' : 'Entrega, paga ao entregador (numerário)';
            $state = match ($p->status) {
                PaymentPartStatus::Pending => $p->kind === PaymentPartKind::Products ? 'À espera do pagamento do cliente' : 'Cobrado na entrega',
                PaymentPartStatus::Submitted => 'Cliente enviou a referência: confirme que recebeu',
                PaymentPartStatus::Confirmed => 'Pago e confirmado',
                PaymentPartStatus::Rejected => 'Pagamento não encontrado: '.($p->rejection_note ?: 'o cliente deve corrigir a referência'),
            };
            $ref = $p->reference ? ' · referência '.e($p->reference) : '';
            $link = $p->receipt !== null
                ? ' · <a href="'.e($receipts->printUrl($p->receipt, 30)).'" target="_blank" rel="noopener" style="text-decoration:underline">Comprovativo '.e($p->receipt->number).'</a>'
                : '';

            return '<div style="margin-bottom:10px"><strong>'.e($title).'</strong> — '.e(Painel::mt($p->amount_minor)).'<br>'
                .e($state).$ref.$link.'</div>';
        })->implode('');

        return new HtmlString($rows !== '' ? $rows : '—');
    }
}
