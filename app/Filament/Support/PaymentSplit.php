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
 * uma tabela com o que se paga a quem, quanto, em que estado e o comprovativo.
 */
class PaymentSplit
{
    public const STATUS = [
        'pending' => 'À espera',
        'submitted' => 'Por confirmar',
        'confirmed' => 'Confirmado',
        'rejected' => 'Não encontrado',
    ];

    public static function section(): Section
    {
        return Section::make('Pagamentos')
            ->icon('heroicon-o-credit-card')
            ->description('O cliente paga os produtos à loja (M-Pesa) e a entrega ao entregador (numerário). Cada parte tem o seu comprovativo.')
            ->visible(fn (Order $record): bool => $record->isDirectPayment())
            ->schema([
                TextEntry::make('payment_split')->hiddenLabel()->html()->state(fn (Order $record): HtmlString => self::render($record)),
            ]);
    }

    public static function render(Order $order): HtmlString
    {
        $receipts = app(ReceiptService::class);

        $rows = $order->paymentParts()->with('receipt')->get()->map(function (PaymentPart $p) use ($receipts): array {
            $products = $p->kind === PaymentPartKind::Products;
            $detail = match ($p->status) {
                PaymentPartStatus::Rejected => $p->rejection_note ?: 'o cliente deve corrigir a referência',
                PaymentPartStatus::Submitted => 'o cliente enviou a referência; a loja confirma',
                PaymentPartStatus::Pending => $products ? 'a aguardar o pagamento do cliente' : 'cobrado ao cliente na entrega',
                PaymentPartStatus::Confirmed => '',
            };

            return [
                $products ? 'Produtos' : 'Entrega',
                $products ? 'Loja (M-Pesa)' : 'Entregador (numerário)',
                Painel::mt($p->amount_minor),
                HtmlTable::badge(self::STATUS[$p->status->value], self::tone($p->status)),
                trim(($p->reference ? 'Ref. '.$p->reference : '').($detail !== '' ? ($p->reference ? ' · ' : '').$detail : '')) ?: '—',
                $p->receipt !== null
                    ? new HtmlString('<a href="'.e($receipts->printUrl($p->receipt, 30)).'" target="_blank" rel="noopener" style="text-decoration:underline">'.e($p->receipt->number).'</a>')
                    : '—',
            ];
        })->all();

        return HtmlTable::render(
            [['label' => 'Parte'], ['label' => 'Quem recebe'], ['label' => 'Valor', 'num' => true], ['label' => 'Estado'], ['label' => 'Detalhe'], ['label' => 'Comprovativo']],
            $rows,
            empty: 'Este pedido ainda não tem pagamentos registados.',
        );
    }

    /** Estado da parte dos produtos (o que a loja confirma), para as listas de pedidos. */
    public static function productsStatus(Order $order): PaymentPartStatus
    {
        $part = $order->paymentParts->first(fn (PaymentPart $p): bool => $p->kind === PaymentPartKind::Products);

        return $part !== null ? $part->status : PaymentPartStatus::Pending;
    }

    public static function tone(PaymentPartStatus $status): string
    {
        return match ($status) {
            PaymentPartStatus::Confirmed => 'ok',
            PaymentPartStatus::Submitted => 'warn',
            PaymentPartStatus::Rejected => 'bad',
            PaymentPartStatus::Pending => '',
        };
    }

    /** Estado para a coluna "Pagamento" das listas: o da parte da loja (directo) ou o do pagamento. */
    public static function listState(Order $order): string
    {
        if ($order->isDirectPayment()) {
            return 'part:'.self::productsStatus($order)->value;
        }

        return $order->payment_status->value;
    }

    public static function listLabel(string $state): string
    {
        return str_starts_with($state, 'part:')
            ? 'Loja: '.mb_strtolower(self::STATUS[substr($state, 5)] ?? substr($state, 5))
            : Painel::label($state, Painel::PAYMENT);
    }

    public static function listColor(string $state): string
    {
        return match ($state) {
            'part:confirmed' => 'success',
            'part:submitted' => 'warning',
            'part:rejected' => 'danger',
            'part:pending' => 'gray',
            default => Painel::color($state),
        };
    }
}
