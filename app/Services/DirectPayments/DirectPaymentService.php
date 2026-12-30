<?php

namespace App\Services\DirectPayments;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentPartKind;
use App\Enums\PaymentPartStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\PaymentPart;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Pagamento directo, em duas partes bem separadas:
 *  1. Produtos: o cliente paga à loja por M-Pesa e envia a referência; a loja confirma que recebeu
 *     e só depois aceita e prepara.
 *  2. Entrega: o entregador cobra a taxa de entrega em numerário e a entrega fecha com o código.
 * A Yafika não recebe nem guarda este dinheiro; a comissão fica registada no razão.
 */
class DirectPaymentService
{
    public function __construct(
        private readonly ReceiptService $receipts,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Antes de criar o pedido: a loja tem de ter onde receber.
     */
    public function assertStoreCanReceive(Store $store): void
    {
        if (! filled($store->mpesa_number)) {
            throw new ApiException('store_payment_not_configured', 'Esta loja ainda não aceita pagamento à loja. Escolha outra forma ou outra loja.', 409);
        }
    }

    /**
     * Cria as duas partes de um pedido novo (dentro da transacção do pedido).
     */
    public function createParts(Order $order): void
    {
        PaymentPart::query()->create([
            'order_id' => $order->id,
            'kind' => PaymentPartKind::Products,
            'payee_type' => 'store',
            'payee_id' => $order->store_id,
            'method' => 'mpesa',
            'amount_minor' => $order->items_subtotal_minor,
            'currency' => $order->currency,
            'status' => PaymentPartStatus::Pending,
        ]);

        if ($order->delivery_fee_minor > 0) {
            PaymentPart::query()->create([
                'order_id' => $order->id,
                'kind' => PaymentPartKind::Delivery,
                'payee_type' => 'courier',
                'payee_id' => null,
                'method' => 'cash',
                'amount_minor' => $order->delivery_fee_minor,
                'currency' => $order->currency,
                'status' => PaymentPartStatus::Pending,
            ]);
        }
    }

    /**
     * O cliente diz com que referência M-Pesa pagou à loja.
     */
    public function submitReference(User $customer, Order $order, string $reference): PaymentPart
    {
        $reference = strtoupper(preg_replace('/\s+/', '', $reference) ?? '');

        if (preg_match('/^[A-Z0-9]{6,30}$/', $reference) !== 1) {
            throw new ApiException('invalid_reference', 'A referência do M-Pesa tem 6 a 30 letras ou números.', 422);
        }

        return DB::transaction(function () use ($customer, $order, $reference): PaymentPart {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== $customer->id) {
                throw new ApiException('order_not_found', 'Pedido não encontrado.', 404);
            }

            $this->assertDirect($locked);

            if ($locked->status !== OrderStatus::PendingPartner) {
                throw new ApiException('payment_not_open', 'Este pedido já não aceita a referência de pagamento.', 409);
            }

            $part = $this->part($locked, PaymentPartKind::Products, true);

            if (! in_array($part->status, [PaymentPartStatus::Pending, PaymentPartStatus::Rejected, PaymentPartStatus::Submitted], true)) {
                throw new ApiException('payment_already_confirmed', 'O pagamento dos produtos já foi confirmado.', 409);
            }

            $used = PaymentPart::query()
                ->where('reference', $reference)
                ->where('payee_id', $locked->store_id)
                ->where('id', '!=', $part->id)
                ->whereIn('status', [PaymentPartStatus::Submitted->value, PaymentPartStatus::Confirmed->value])
                ->exists();

            if ($used) {
                throw new ApiException('reference_already_used', 'Esta referência já foi usada noutro pedido.', 409);
            }

            $part->forceFill([
                'reference' => $reference,
                'status' => PaymentPartStatus::Submitted,
                'submitted_at' => now(),
                'rejection_note' => null,
            ])->save();

            $this->notifications->notifyStore($locked->store_id, NotificationType::StorePaymentSubmitted, ['number' => $locked->number], ['order_id' => $locked->id]);

            return $part;
        });
    }

    /**
     * A loja confirma que o dinheiro dos produtos chegou. Emite o comprovativo.
     */
    public function confirmProducts(User $partner, Order $order): PaymentPart
    {
        Gate::forUser($partner)->authorize('partnerAct', $order);

        return DB::transaction(function () use ($partner, $order): PaymentPart {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertDirect($locked);

            $part = $this->part($locked, PaymentPartKind::Products, true);

            if ($part->status === PaymentPartStatus::Confirmed) {
                return $part;
            }

            if ($part->status !== PaymentPartStatus::Submitted) {
                throw new ApiException('payment_not_submitted', 'O cliente ainda não enviou a referência do pagamento.', 409);
            }

            if ($locked->status->isTerminal()) {
                throw new ApiException('order_closed', 'Este pedido já está fechado.', 409);
            }

            $part->forceFill(['status' => PaymentPartStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by' => $partner->id])->save();

            $receipt = $this->receipts->issue($part, $partner);

            $this->audit->record('payment.products_confirmed', $locked, [], ['reference' => $part->reference, 'receipt' => $receipt->number], $partner);
            $this->notifications->notifyUser($locked->user_id, NotificationType::PaymentConfirmed, ['number' => $locked->number], ['order_id' => $locked->id]);

            return $part;
        });
    }

    /**
     * A loja não encontrou o pagamento. O cliente pode corrigir a referência.
     */
    public function rejectProducts(User $partner, Order $order, string $note): PaymentPart
    {
        Gate::forUser($partner)->authorize('partnerAct', $order);

        return DB::transaction(function () use ($partner, $order, $note): PaymentPart {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertDirect($locked);

            $part = $this->part($locked, PaymentPartKind::Products, true);

            if ($part->status !== PaymentPartStatus::Submitted) {
                throw new ApiException('payment_not_submitted', 'Não há nenhuma referência para recusar.', 409);
            }

            $part->forceFill(['status' => PaymentPartStatus::Rejected, 'rejection_note' => mb_substr(trim($note), 0, 200) ?: null])->save();

            $this->audit->record('payment.products_not_received', $locked, [], ['reference' => $part->reference], $partner);
            $this->notifications->notifyUser($locked->user_id, NotificationType::PaymentNotReceived, ['number' => $locked->number], ['order_id' => $locked->id]);

            return $part;
        });
    }

    /**
     * Impede aceitar um pedido directo sem o pagamento dos produtos confirmado.
     */
    public function assertCanAccept(Order $order): void
    {
        if (! $order->isDirectPayment()) {
            return;
        }

        $part = PaymentPart::query()->where('order_id', $order->id)->where('kind', PaymentPartKind::Products->value)->first();

        if ($part === null || $part->status !== PaymentPartStatus::Confirmed) {
            throw new ApiException('payment_not_confirmed', 'Confirme primeiro que recebeu o pagamento dos produtos.', 409, ['order_id' => $order->id]);
        }
    }

    /**
     * Depois de a loja confirmar que recebeu, o cliente já não cancela sozinho:
     * a devolução do dinheiro é combinada com a loja, que o recebeu.
     */
    public function assertCustomerCanCancel(Order $order): void
    {
        if (! $order->isDirectPayment()) {
            return;
        }

        $confirmed = PaymentPart::query()
            ->where('order_id', $order->id)
            ->where('kind', PaymentPartKind::Products->value)
            ->where('status', PaymentPartStatus::Confirmed->value)
            ->exists();

        if ($confirmed) {
            throw new ApiException('cancel_after_payment', 'A loja já confirmou o seu pagamento. Fale com a loja para cancelar e combinar a devolução do valor.', 409);
        }
    }

    /**
     * Entrega concluída com o código: a taxa foi cobrada ao cliente. Emite o comprovativo da entrega.
     */
    public function confirmDelivery(Order $order, User $courier): void
    {
        if (! $order->isDirectPayment()) {
            return;
        }

        DB::transaction(function () use ($order, $courier): void {
            $part = PaymentPart::query()
                ->where('order_id', $order->id)
                ->where('kind', PaymentPartKind::Delivery->value)
                ->lockForUpdate()
                ->first();

            if ($part !== null && $part->status !== PaymentPartStatus::Confirmed) {
                $part->forceFill([
                    'status' => PaymentPartStatus::Confirmed,
                    'payee_id' => $courier->id,
                    'confirmed_at' => now(),
                    'confirmed_by' => $courier->id,
                ])->save();

                $this->receipts->issue($part, $courier, $courier);
            }

            $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
        });
    }

    private function assertDirect(Order $order): void
    {
        if (! $order->isDirectPayment()) {
            throw new ApiException('not_direct_payment', 'Este pedido não usa o pagamento directo.', 409);
        }
    }

    private function part(Order $order, PaymentPartKind $kind, bool $required): PaymentPart
    {
        $part = PaymentPart::query()->where('order_id', $order->id)->where('kind', $kind->value)->first();

        if ($part === null && $required) {
            throw new ApiException('payment_part_missing', 'Pagamento do pedido não encontrado.', 404);
        }

        return $part;
    }
}
