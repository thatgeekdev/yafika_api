<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Enums\SettingKey;
use App\Exceptions\ApiException;
use App\Models\CashRemittance;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * Numerário nas mãos de cada entregador: o que cobrou nas entregas em dinheiro
 * menos o que já entregou à Yafika.
 */
class CashControlService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PlatformSettings $settings,
    ) {}

    public function collected(User $courier): int
    {
        return (int) Order::query()
            ->where('payment_method', PaymentMethod::Cash->value)
            ->whereIn('id', Delivery::query()
                ->where('courier_id', $courier->id)
                ->where('status', DeliveryStatus::Delivered->value)
                ->select('order_id'))
            ->sum('total_minor');
    }

    /**
     * Entregas feitas menos reversões: o valor líquido já entregue à Yafika.
     */
    public function remitted(User $courier): int
    {
        $rows = CashRemittance::query()->where('courier_id', $courier->id)
            ->selectRaw('COALESCE(SUM(CASE WHEN reversal_of_id IS NULL THEN amount_minor ELSE -amount_minor END), 0) AS net')
            ->value('net');

        return (int) $rows;
    }

    public function held(User $courier): int
    {
        return $this->collected($courier) - $this->remitted($courier);
    }

    /**
     * Se uma entrega em numerário de $orderTotalMinor passa o limite configurado.
     */
    public function limit(): ?int
    {
        return $this->settings->int(SettingKey::CashLimitMinor);
    }

    public function wouldExceedLimit(User $courier, int $orderTotalMinor): bool
    {
        $limit = $this->limit();

        return $limit !== null && $this->held($courier) + $orderTotalMinor > $limit;
    }

    public function remit(User $operator, User $courier, int $amountMinor, ?string $note): CashRemittance
    {
        return DB::transaction(function () use ($operator, $courier, $amountMinor, $note): CashRemittance {
            // Serializa os registos do mesmo entregador.
            User::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();

            if ($amountMinor > $this->held($courier)) {
                throw new ApiException('remittance_exceeds_cash', 'O valor é maior do que o numerário em poder do entregador.', 422, ['held_minor' => $this->held($courier)]);
            }

            $row = CashRemittance::query()->create([
                'courier_id' => $courier->id,
                'amount_minor' => $amountMinor,
                'currency' => 'MZN',
                'received_by' => $operator->id,
                'note' => $note,
                'created_at' => now(),
            ]);

            $this->audit->record('cash.remitted', $row, [], ['courier_id' => $courier->id, 'amount_minor' => $amountMinor], $operator);

            return $row;
        });
    }

    /**
     * Corrige um registo errado com outro de sentido contrário; o original fica.
     */
    public function reverse(User $operator, CashRemittance $remittance, string $reason): CashRemittance
    {
        return DB::transaction(function () use ($operator, $remittance, $reason): CashRemittance {
            if ($remittance->reversal_of_id !== null) {
                throw new ApiException('remittance_is_reversal', 'Este registo já é uma correcção.', 409);
            }

            if (CashRemittance::query()->where('reversal_of_id', $remittance->id)->exists()) {
                throw new ApiException('remittance_already_reversed', 'Este registo já foi corrigido.', 409);
            }

            $row = CashRemittance::query()->create([
                'courier_id' => $remittance->courier_id,
                'amount_minor' => $remittance->amount_minor,
                'currency' => $remittance->currency,
                'received_by' => $operator->id,
                'reversal_of_id' => $remittance->id,
                'note' => $reason,
                'created_at' => now(),
            ]);

            $this->audit->record('cash.remittance_reversed', $row, [], ['reversal_of_id' => $remittance->id], $operator);

            return $row;
        });
    }
}
