<?php

namespace App\Services\Settlements;

use App\Exceptions\ApiException;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\SettlementBatch;
use App\Models\SettlementLine;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Delivery\CashControlService;
use App\Services\Ledger\LedgerPostingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Liquidações semanais a lojas e a entregadores, geradas a partir do razão.
 *
 * Cada lançamento do razão entra em, no máximo, um lote de cada tipo (restrição única
 * na base de dados), por isso nada se paga duas vezes. O lote depois de gerado não se altera;
 * só se marca como pago, uma vez, com a referência da transferência.
 */
class SettlementService
{
    public const TZ = 'Africa/Maputo';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CashControlService $cash,
    ) {}

    /**
     * @param  string  $kind  store | courier
     */
    public function generate(User $admin, string $kind, string $weekStart): SettlementBatch
    {
        $start = CarbonImmutable::parse($weekStart, self::TZ)->startOfDay();

        if (! $start->isMonday()) {
            throw new ApiException('invalid_period', 'A semana começa numa segunda-feira.', 422);
        }

        $end = $start->addDays(6);

        if (! $end->lt(CarbonImmutable::now(self::TZ)->startOfDay())) {
            throw new ApiException('period_not_finished', 'A semana ainda não terminou.', 422);
        }

        return DB::transaction(function () use ($admin, $kind, $start, $end): SettlementBatch {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('settlement-'.$kind)]);

            if (SettlementBatch::query()->where('kind', $kind)->whereDate('period_start', $start->toDateString())->exists()) {
                throw new ApiException('settlement_exists', 'Já existe um lote para esta semana.', 409);
            }

            $entries = LedgerEntry::query()
                ->where('account_type', $kind)
                // Pagamento directo: a loja e o entregador já receberam; não há nada a pagar-lhes.
                ->whereNotIn('order_id', Order::query()->where('payment_method', 'direct')->select('id'))
                ->where('created_at', '>=', $start->utc())
                ->where('created_at', '<', $end->addDay()->utc())
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('settlement_entries')
                    ->whereColumn('settlement_entries.ledger_entry_id', 'ledger_entries.id')
                    ->where('settlement_entries.kind', $kind))
                ->orderBy('id')
                ->get();

            if ($entries->isEmpty()) {
                throw new ApiException('nothing_to_settle', 'Não há movimentos por liquidar nesta semana.', 409);
            }

            $batch = SettlementBatch::query()->create([
                'kind' => $kind,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'status' => 'generated',
                'currency' => 'MZN',
                'generated_by' => $admin->id,
                'generated_at' => now(),
            ]);

            $orders = Order::query()->whereIn('id', $entries->pluck('order_id')->filter()->unique())->get()->keyBy('id');

            foreach ($entries->groupBy('account_id') as $accountId => $rows) {
                $this->insertLine($batch, $kind, (int) $accountId, $rows, $orders, $admin);
            }

            DB::table('settlement_entries')->insert(
                $entries->map(fn (LedgerEntry $e): array => ['batch_id' => $batch->id, 'kind' => $kind, 'ledger_entry_id' => $e->id])->all(),
            );

            $this->audit->record('settlement.generated', $batch, [], [
                'kind' => $kind, 'period_start' => $start->toDateString(), 'lines' => $batch->lines()->count(),
            ], $admin);

            return $batch;
        });
    }

    public function markPaid(User $admin, SettlementBatch $batch, string $reference): SettlementBatch
    {
        return DB::transaction(function () use ($admin, $batch, $reference): SettlementBatch {
            /** @var SettlementBatch $locked */
            $locked = SettlementBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                throw new ApiException('settlement_already_paid', 'Este lote já foi marcado como pago.', 409);
            }

            $locked->forceFill([
                'status' => 'paid',
                'paid_by' => $admin->id,
                'paid_at' => now(),
                'payment_reference' => $reference,
            ])->save();

            $this->audit->record('settlement.paid', $locked, [], ['reference' => $reference], $admin);

            return $locked;
        });
    }

    /**
     * CSV do lote para a contabilidade (UTF-8 com BOM, para o Excel ler os acentos).
     */
    public function csv(SettlementBatch $batch): string
    {
        $lines = $batch->lines()->orderBy('account_id')->get();

        $names = $batch->kind === 'store'
            ? Store::query()->whereIn('id', $lines->pluck('account_id'))->pluck('name', 'id')
            : User::query()->whereIn('id', $lines->pluck('account_id'))->pluck('name', 'id');

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['lote', 'tipo', 'inicio', 'fim', 'conta_id', 'nome', 'pedidos', 'vendas', 'comissao', 'valor_bruto', 'numerario_descontado', 'a_pagar', 'moeda', 'estado', 'referencia'], ',', '"', '\\');

        foreach ($lines as $line) {
            fputcsv($out, [
                $batch->id,
                $batch->kind,
                $batch->period_start->toDateString(),
                $batch->period_end->toDateString(),
                $line->account_id,
                $this->safe((string) ($names[$line->account_id] ?? '')),
                $line->orders_count,
                $this->money($line->sales_minor),
                $this->money($line->commission_minor),
                $this->money($line->gross_minor),
                $this->money($line->cash_deducted_minor),
                $this->money($line->net_minor),
                $batch->currency,
                $batch->status,
                $this->safe((string) $batch->payment_reference),
            ], ',', '"', '\\');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF".$csv;
    }

    /**
     * @param  Collection<int, LedgerEntry>  $rows
     * @param  Collection<int, Order>  $orders
     */
    private function insertLine(SettlementBatch $batch, string $kind, int $accountId, Collection $rows, Collection $orders, User $admin): void
    {
        $gross = 0;
        $sales = 0;
        $commission = 0;
        $count = 0;

        foreach ($rows as $entry) {
            $gross += $entry->direction === 'credit' ? $entry->amount_minor : -$entry->amount_minor;

            $order = $entry->order_id !== null ? $orders->get($entry->order_id) : null;
            $sign = $entry->entry_type === LedgerPostingService::REVERSED ? -1 : 1;

            if ($kind === 'store' && $order !== null) {
                $sales += $sign * $order->items_subtotal_minor;
                $commission += $sign * (int) $order->commission_minor;
            }

            if ($entry->entry_type === LedgerPostingService::COMPLETED) {
                $count++;
            }
        }

        $deducted = 0;

        // Entregadores: o numerário que ainda têm consigo desconta-se do que se lhes paga.
        if ($kind === 'courier' && $gross > 0) {
            $courier = User::query()->findOrFail($accountId);
            $deducted = min($gross, max(0, $this->cash->held($courier)));

            if ($deducted > 0) {
                $this->cash->remit($admin, $courier, $deducted, 'Compensado na liquidação #'.$batch->id);
            }
        }

        SettlementLine::query()->create([
            'batch_id' => $batch->id,
            'account_type' => $kind,
            'account_id' => $accountId,
            'orders_count' => $count,
            'sales_minor' => $sales,
            'commission_minor' => $commission,
            'gross_minor' => $gross,
            'cash_deducted_minor' => $deducted,
            'net_minor' => $gross - $deducted,
        ]);
    }

    private function money(int $minor): string
    {
        $abs = abs($minor);

        return ($minor < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Impede que o Excel execute uma célula que comece por = + - @.
     */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
