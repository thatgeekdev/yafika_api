<?php

namespace App\Services\Ledger;

use App\Exceptions\ApiException;
use App\Models\LedgerEntry;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cria os lançamentos do razão de um pedido.
 *
 * Pedido concluído (partida dobrada, soma zero):
 *   débito  cliente    total
 *   crédito loja       subtotal dos itens − comissão
 *   crédito Yafika     comissão + parte da entrega que não é do entregador
 *   crédito entregador parte da entrega do entregador
 *
 * Inversão total: os mesmos lançamentos com os sentidos trocados (compensatório;
 * os originais nunca se tocam). Reembolsos parciais esperam por uma política aprovada.
 *
 * Quem conclui a entrega (Fase 6) chama postOrderCompleted com o entregador.
 * Proposta técnica, a validar por um profissional de contabilidade.
 */
class LedgerPostingService
{
    public const COMPLETED = 'order_completed';

    public const REVERSED = 'order_reversed';

    /**
     * @return string|null ID do grupo criado, ou nulo se o pedido já estava lançado
     */
    public function postOrderCompleted(Order $order, ?int $courierUserId = null): ?string
    {
        if ($order->commission_minor === null || $order->store_amount_minor === null) {
            throw new ApiException(
                'commission_not_set',
                'O parceiro ainda não tem comissão definida: não é possível lançar este pedido.',
                409,
                ['order_id' => $order->id],
            );
        }

        if ($order->courier_amount_minor > 0 && $courierUserId === null) {
            throw new ApiException(
                'courier_required',
                'É preciso indicar o entregador para lançar o valor da entrega.',
                409,
                ['order_id' => $order->id],
            );
        }

        return DB::transaction(function () use ($order, $courierUserId): ?string {
            if (LedgerEntry::query()->where('order_id', $order->id)->where('entry_type', self::COMPLETED)->exists()) {
                return null;
            }

            $platformDelivery = $order->delivery_fee_minor - $order->courier_amount_minor;
            $groupId = (string) Str::ulid();

            $this->insert($order, $groupId, self::COMPLETED, [
                ['customer', $order->user_id, 'debit', $order->total_minor],
                ['store', $order->store_id, 'credit', $order->store_amount_minor],
                ['yafika', null, 'credit', $order->commission_minor + $platformDelivery],
                ['courier', $courierUserId, 'credit', $order->courier_amount_minor],
            ], 'Pedido '.$order->number.' concluído');

            return $groupId;
        });
    }

    /**
     * Anula um pedido já lançado com lançamentos de sentido contrário.
     *
     * @return string|null ID do grupo criado, ou nulo se não havia nada para anular ou já foi anulado
     */
    public function reverseOrder(Order $order, string $reason): ?string
    {
        return DB::transaction(function () use ($order, $reason): ?string {
            $original = LedgerEntry::query()->where('order_id', $order->id)->where('entry_type', self::COMPLETED)->get();

            if ($original->isEmpty() || LedgerEntry::query()->where('order_id', $order->id)->where('entry_type', self::REVERSED)->exists()) {
                return null;
            }

            $groupId = (string) Str::ulid();

            $lines = $original->map(fn (LedgerEntry $e) => [
                $e->account_type, $e->account_id, $e->direction === 'debit' ? 'credit' : 'debit', $e->amount_minor,
            ])->all();

            $this->insert($order, $groupId, self::REVERSED, $lines, 'Anulação do pedido '.$order->number.': '.$reason);

            return $groupId;
        });
    }

    /**
     * @param  list<array{0: string, 1: int|null, 2: string, 3: int}>  $lines
     */
    private function insert(Order $order, string $groupId, string $type, array $lines, string $description): void
    {
        $now = now();

        foreach ($lines as [$accountType, $accountId, $direction, $amount]) {
            // Uma conta com valor zero (por exemplo, sem entrega) não gera linha.
            if ($amount <= 0) {
                continue;
            }

            LedgerEntry::query()->create([
                'group_id' => $groupId,
                'order_id' => $order->id,
                'entry_type' => $type,
                'account_type' => $accountType,
                'account_id' => $accountId,
                'direction' => $direction,
                'amount_minor' => $amount,
                'currency' => $order->currency,
                'description' => mb_substr($description, 0, 200),
                'created_at' => $now,
            ]);
        }
    }
}
