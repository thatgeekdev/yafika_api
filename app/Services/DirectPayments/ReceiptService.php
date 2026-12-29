<?php

namespace App\Services\DirectPayments;

use App\Enums\PaymentPartKind;
use App\Models\Order;
use App\Models\PaymentPart;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Emite os comprovativos. Cada parte paga tem um comprovativo, numerado em sequência
 * (a sequência é da base de dados, por isso nunca repete nem salta por corrida).
 * O comprovativo guarda os nomes e valores do momento: não muda se a loja mudar de nome.
 */
class ReceiptService
{
    public function issue(PaymentPart $part, ?User $issuer = null, ?User $courier = null): Receipt
    {
        $existing = Receipt::query()->where('payment_part_id', $part->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $order = Order::query()->with(['customer', 'store', 'items'])->findOrFail($part->order_id);
        $isProducts = $part->kind === PaymentPartKind::Products;

        return DB::transaction(function () use ($part, $issuer, $courier, $order, $isProducts): Receipt {
            $next = (int) DB::selectOne("SELECT nextval('receipt_number_seq') AS n")->n;

            return Receipt::query()->create([
                'number' => sprintf('YF-%s-%06d', now('Africa/Maputo')->format('Y'), $next),
                'order_id' => $order->id,
                'payment_part_id' => $part->id,
                'kind' => $part->kind->value,
                'order_number' => $order->number,
                'store_id' => $order->store_id,
                'payer_name' => $order->customer->name,
                'payer_phone' => $order->customer->phone,
                'payee_name' => $isProducts ? $order->store->name : ($courier->name ?? 'Entregador Yafika'),
                'payee_phone' => $isProducts ? ($order->store->mpesa_number ?? $order->store->phone) : $courier?->phone,
                'amount_minor' => $part->amount_minor,
                'currency' => $part->currency,
                'method' => $part->method,
                'reference' => $part->reference,
                'lines' => $isProducts
                    ? $order->items->map(fn ($item) => [
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'unit_price_minor' => $item->unit_price_minor,
                        'line_total_minor' => $item->line_total_minor,
                    ])->all()
                    : [['name' => 'Taxa de entrega do pedido '.$order->number, 'quantity' => 1, 'unit_price_minor' => $part->amount_minor, 'line_total_minor' => $part->amount_minor]],
                'issued_at' => now(),
                'issued_by' => $issuer?->id,
            ]);
        });
    }

    /**
     * Endereço temporário e assinado da página imprimível. Quem o recebe de uma sessão
     * autorizada (cliente, loja ou Yafika) pode abri-lo sem iniciar sessão no navegador.
     */
    public function printUrl(Receipt $receipt, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('receipts.print', now()->addMinutes($minutes), ['receipt' => $receipt->id]);
    }
}
