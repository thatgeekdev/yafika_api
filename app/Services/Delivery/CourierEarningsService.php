<?php

namespace App\Services\Delivery;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ganhos do entregador, lidos do razão (nunca de contas feitas à mão).
 * Os dias contam-se na hora de Maputo.
 */
class CourierEarningsService
{
    private const TZ = 'Africa/Maputo';

    /**
     * @return array{currency: string, today_minor: int, week_minor: int, days: list<array{date: string, deliveries: int, amount_minor: int}>}
     */
    public function summary(User $courier, int $days = 14): array
    {
        $tz = self::TZ;
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays($days - 1);

        // Anulações (pedido reembolsado) entram com sinal contrário.
        $rows = DB::table('ledger_entries')
            ->selectRaw('(created_at AT TIME ZONE ?)::date AS day', [$tz])
            ->selectRaw("SUM(CASE WHEN direction = 'credit' THEN amount_minor ELSE -amount_minor END) AS amount")
            ->selectRaw("COUNT(*) FILTER (WHERE entry_type = 'order_completed') AS deliveries")
            ->where('account_type', 'courier')
            ->where('account_id', $courier->id)
            ->where('created_at', '>=', $from->utc())
            ->groupBy('day')
            ->get()
            ->keyBy(fn ($r): string => (string) $r->day);

        $list = [];
        for ($d = $today; $d >= $from; $d = $d->subDay()) {
            $key = $d->toDateString();
            $row = $rows->get($key);
            $list[] = [
                'date' => $key,
                'deliveries' => (int) ($row->deliveries ?? 0),
                'amount_minor' => (int) ($row->amount ?? 0),
            ];
        }

        $weekStart = $today->startOfWeek();
        $week = 0;
        foreach ($list as $item) {
            if ($item['date'] >= $weekStart->toDateString()) {
                $week += $item['amount_minor'];
            }
        }

        return [
            'currency' => 'MZN',
            'today_minor' => $list[0]['amount_minor'],
            'week_minor' => $week,
            'days' => $list,
        ];
    }
}
