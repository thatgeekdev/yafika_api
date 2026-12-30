<?php

namespace App\Services\Commissions;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Exceptions\ApiException;
use App\Filament\Support\Painel;
use App\Models\CommissionPayment;
use App\Models\CommissionStoreRow;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Comissões a receber das lojas nos pedidos de pagamento directo.
 *
 * Nestes pedidos a loja recebe do cliente o valor todo dos produtos, por isso é ela
 * que deve a comissão à Yafika. A comissão devida é a que ficou gravada em cada pedido
 * (nunca se recalcula); o saldo é o que é devido menos o que a loja já pagou.
 *
 * Gera comissão: pedido de pagamento directo, concluído e não anulado no razão.
 * Recusados e cancelados não devem nada.
 */
class CommissionReceivableService
{
    public const TZ = 'Africa/Maputo';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Pedidos que geram comissão a receber.
     *
     * @return Builder<Order>
     */
    public function dueOrders(): Builder
    {
        return Order::query()
            ->where('orders.payment_method', PaymentMethod::Direct->value)
            ->where('orders.status', OrderStatus::Completed->value)
            ->whereNotNull('orders.commission_minor')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries')
                ->whereColumn('ledger_entries.order_id', 'orders.id')
                ->where('ledger_entries.entry_type', 'order_reversed'));
    }

    /**
     * Uma linha por loja com os números do período (datas de Maputo, inclusivas) e o
     * saldo em aberto de sempre. Pode ordenar-se e filtrar-se por qualquer coluna.
     *
     * @return Builder<CommissionStoreRow>
     */
    public function storesQuery(?string $from = null, ?string $until = null): Builder
    {
        [$start, $end] = $this->range($from, $until);

        $dueIn = function (string $expression) use ($start, $end): Builder {
            $query = $this->dueOrders()->selectRaw($expression)->whereColumn('orders.store_id', 'stores.id');

            if ($start !== null) {
                $query->where('orders.completed_at', '>=', $start);
            }

            if ($end !== null) {
                $query->where('orders.completed_at', '<', $end);
            }

            return $query;
        };

        $receivedIn = function (?CarbonImmutable $start, ?CarbonImmutable $end): Builder {
            $query = CommissionPayment::query()
                ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount_minor ELSE -amount_minor END), 0)::bigint")
                ->whereColumn('commission_payments.store_id', 'stores.id');

            if ($start !== null) {
                $query->where('commission_payments.paid_at', '>=', $start);
            }

            if ($end !== null) {
                $query->where('commission_payments.paid_at', '<', $end);
            }

            return $query;
        };

        $inner = Store::query()
            ->select('stores.*')
            ->selectSub($dueIn('COUNT(*)::bigint'), 'orders_count')
            ->selectSub($dueIn('COALESCE(SUM(orders.items_subtotal_minor), 0)::bigint'), 'sales_minor')
            ->selectSub($dueIn('COALESCE(SUM(orders.commission_minor), 0)::bigint'), 'due_minor')
            ->selectSub($receivedIn($start, $end), 'received_minor')
            ->selectSub($this->dueOrders()->selectRaw('COALESCE(SUM(orders.commission_minor), 0)::bigint')->whereColumn('orders.store_id', 'stores.id'), 'due_total_minor')
            ->selectSub($receivedIn(null, null), 'received_total_minor')
            // Sem pedidos directos concluídos nem recebimentos, a loja não entra no relatório.
            ->where(fn ($q) => $q
                ->whereExists($this->dueOrders()->selectRaw('1')->whereColumn('orders.store_id', 'stores.id'))
                ->orWhereExists(CommissionPayment::query()->selectRaw('1')->whereColumn('commission_payments.store_id', 'stores.id')));

        // O saldo calcula-se num nível à parte para ser uma coluna a sério: assim ordena-se,
        // filtra-se e conta-se (a paginação) sem que o alias se perca.
        $withBalance = DB::query()
            ->fromSub($inner, 'base')
            ->select('base.*')
            ->selectRaw('(base.due_total_minor - base.received_total_minor) AS balance_minor');

        return CommissionStoreRow::query()->fromSub($withBalance, 'stores');
    }

    /**
     * Totais do período para os cartões do topo.
     *
     * @return array{due_minor: int, received_minor: int, balance_minor: int, stores_owing: int}
     */
    public function totals(?string $from = null, ?string $until = null): array
    {
        $row = DB::query()
            ->fromSub($this->storesQuery($from, $until), 's')
            ->selectRaw('COALESCE(SUM(due_minor), 0)::bigint AS due_minor')
            ->selectRaw('COALESCE(SUM(received_minor), 0)::bigint AS received_minor')
            ->selectRaw('COALESCE(SUM(balance_minor), 0)::bigint AS balance_minor')
            ->selectRaw('COUNT(*) FILTER (WHERE balance_minor > 0) AS stores_owing')
            ->first();

        return [
            'due_minor' => (int) ($row->due_minor ?? 0),
            'received_minor' => (int) ($row->received_minor ?? 0),
            'balance_minor' => (int) ($row->balance_minor ?? 0),
            'stores_owing' => (int) ($row->stores_owing ?? 0),
        ];
    }

    /** Quanto a loja ainda deve à Yafika, em centavos. */
    public function balanceFor(Store $store): int
    {
        $due = (int) $this->dueOrders()->where('orders.store_id', $store->id)->sum('orders.commission_minor');

        return $due - $this->receivedFor($store);
    }

    /** O que a loja já pagou (pagamentos menos estornos). */
    public function receivedFor(Store $store): int
    {
        return (int) CommissionPayment::query()
            ->where('store_id', $store->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount_minor ELSE -amount_minor END), 0)::bigint AS total")
            ->value('total');
    }

    /**
     * Regista que a loja pagou (parte de) a comissão à Yafika.
     */
    public function register(
        User $admin,
        Store $store,
        int $amountMinor,
        CarbonInterface $paidAt,
        string $method,
        ?string $reference = null,
        ?string $note = null,
    ): CommissionPayment {
        $this->authorize($admin);

        if (! array_key_exists($method, CommissionPayment::METHODS)) {
            throw new ApiException('invalid_method', 'Escolha como a loja pagou.', 422);
        }

        if ($amountMinor <= 0) {
            throw new ApiException('invalid_amount', 'O valor tem de ser maior do que zero.', 422);
        }

        if ($paidAt->isFuture()) {
            throw new ApiException('invalid_date', 'A data do pagamento não pode estar no futuro.', 422);
        }

        $reference = filled($reference) ? trim((string) $reference) : null;
        $note = filled($note) ? Str::limit(trim((string) $note), 300, '') : null;

        return DB::transaction(function () use ($admin, $store, $amountMinor, $paidAt, $method, $reference, $note): CommissionPayment {
            $this->lock($store);

            $balance = $this->balanceFor($store);

            if ($amountMinor > $balance) {
                throw new ApiException(
                    'exceeds_balance',
                    'O valor é maior do que o saldo em aberto desta loja ('.Painel::mt($balance).').',
                    422,
                    ['balance_minor' => $balance],
                );
            }

            if ($reference !== null && CommissionPayment::query()->where('store_id', $store->id)->where('kind', CommissionPayment::KIND_PAYMENT)->where('reference', $reference)->exists()) {
                throw new ApiException('reference_already_used', 'Esta referência já foi registada para esta loja.', 409);
            }

            $payment = CommissionPayment::query()->create([
                'store_id' => $store->id,
                'kind' => CommissionPayment::KIND_PAYMENT,
                'amount_minor' => $amountMinor,
                'currency' => 'MZN',
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'paid_at' => $paidAt,
                'registered_by' => $admin->id,
                'created_at' => now(),
            ]);

            $this->audit->record('commission_payment.registered', $payment, [], [
                'store_id' => $store->id,
                'amount_minor' => $amountMinor,
                'method' => $method,
                'reference' => $reference,
            ], $admin);

            return $payment;
        });
    }

    /**
     * Estorna um recebimento registado por engano, com um lançamento novo que aponta para ele.
     */
    public function reverse(User $admin, CommissionPayment $payment, string $reason): CommissionPayment
    {
        $this->authorize($admin);

        $reason = trim($reason);

        if (mb_strlen($reason) < 3) {
            throw new ApiException('reason_required', 'Explique o motivo do estorno.', 422);
        }

        return DB::transaction(function () use ($admin, $payment, $reason): CommissionPayment {
            $this->lock($payment->store_id);

            if ($payment->kind !== CommissionPayment::KIND_PAYMENT) {
                throw new ApiException('not_reversible', 'Só se estornam pagamentos, não estornos.', 409);
            }

            if (CommissionPayment::query()->where('reverses_id', $payment->id)->exists()) {
                throw new ApiException('already_reversed', 'Este pagamento já foi estornado.', 409);
            }

            $reversal = CommissionPayment::query()->create([
                'store_id' => $payment->store_id,
                'kind' => CommissionPayment::KIND_REVERSAL,
                'reverses_id' => $payment->id,
                'amount_minor' => $payment->amount_minor,
                'currency' => $payment->currency,
                'method' => $payment->method,
                'reference' => null,
                'note' => Str::limit('Estorno: '.$reason, 300, ''),
                'paid_at' => now(),
                'registered_by' => $admin->id,
                'created_at' => now(),
            ]);

            $this->audit->record('commission_payment.reversed', $reversal, [], [
                'reverses_id' => $payment->id,
                'amount_minor' => $payment->amount_minor,
                'reason' => $reason,
            ], $admin);

            return $reversal;
        });
    }

    private function authorize(User $admin): void
    {
        if (! $admin->can(PermissionName::SettlementsManage->value)) {
            throw new ApiException('forbidden', 'Não tem permissão para registar comissões.', 403);
        }
    }

    /** Um registo de cada vez por loja, para o saldo não passar do que deve. */
    private function lock(Store|int $store): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(?, ?)', [7101, $store instanceof Store ? $store->id : $store]);
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} início (inclusivo) e fim (exclusivo), em UTC
     */
    private function range(?string $from, ?string $until): array
    {
        $start = filled($from) ? CarbonImmutable::parse($from, self::TZ)->startOfDay()->utc() : null;
        $end = filled($until) ? CarbonImmutable::parse($until, self::TZ)->addDay()->startOfDay()->utc() : null;

        return [$start, $end];
    }
}
