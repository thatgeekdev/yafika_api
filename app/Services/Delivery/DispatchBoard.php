<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Support\Painel;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Reports\DashboardMetrics;
use App\Support\Geo\Distance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monta o que a consola de despacho mostra: entregas à espera (com a urgência, os
 * entregadores livres por distância e um mapa simples), ofertas pendentes, entregas
 * em curso e o resumo. Só lê; quem oferece é o DispatchService.
 */
class DispatchBoard
{
    /** Minutos de espera a partir dos quais a entrega fica "a ficar tarde" (amarelo). */
    public const WARN_MINUTES = 5;

    /** Etapas de uma entrega em curso, por ordem. */
    public const STAGES = [
        'assigned' => 'A caminho da loja',
        'at_store' => 'Na loja',
        'picked_up' => 'A caminho do cliente',
        'at_destination' => 'Chegou ao cliente',
    ];

    public function __construct(private readonly CashControlService $cash) {}

    /**
     * @return array{summary: array<string, int>, waiting: list<array<string, mixed>>, offered: list<array<string, mixed>>, active: list<array<string, mixed>>, couriers: list<array<string, mixed>>}
     */
    public function build(): array
    {
        $deliveries = Delivery::query()
            ->whereIn('status', [DeliveryStatus::Unassigned->value, DeliveryStatus::Offered->value, ...DeliveryStatus::activeValues()])
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value]))
            ->with(['order.store', 'courier'])
            ->orderBy('created_at')
            ->get();

        $presences = CourierPresence::query()->where('is_online', true)->get()->keyBy('user_id');
        $busyIds = Delivery::query()->whereIn('status', DeliveryStatus::activeValues())->pluck('courier_id')->all();
        $pending = DeliveryOffer::query()
            ->where('status', OfferStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->with('courier')
            ->get();
        $withOffer = $pending->pluck('courier_id')->all();

        $onlineUsers = User::query()->whereIn('id', $presences->keys())->with('courierProfile')->get()
            ->filter(fn (User $u): bool => $u->canReceiveDeliveries());
        $free = $onlineUsers->filter(fn (User $u): bool => ! in_array($u->id, $busyIds, true) && ! in_array($u->id, $withOffer, true));

        $stats = $this->courierStats($free->pluck('id')->all());
        $limit = $this->cash->limit();

        $waiting = [];
        $offered = [];
        $active = [];

        foreach ($deliveries as $delivery) {
            if ($delivery->status === DeliveryStatus::Unassigned) {
                $waiting[] = $this->waitingRow($delivery, $free, $presences, $stats, $limit);
            } elseif ($delivery->status === DeliveryStatus::Offered) {
                $offered[] = $this->offeredRow($delivery, $pending);
            } else {
                $active[] = $this->activeRow($delivery);
            }
        }

        $couriers = $free->map(fn (User $c): array => [
            'id' => $c->id,
            'name' => $c->name,
            'seen' => $presences->get($c->id)?->located_at?->diffForHumans() ?? 'sem posição',
            ...$this->statFor($stats, $c->id, $limit),
        ])->values()->all();

        $late = count(array_filter($waiting, fn (array $w): bool => $w['urgency'] === 'late'));

        return [
            'summary' => [
                'waiting' => count($waiting),
                'late' => $late,
                'offered' => count($offered),
                'active' => count($active),
                'free' => $free->count(),
                'busy' => $onlineUsers->count() - $free->count(),
            ],
            'waiting' => $waiting,
            'offered' => $offered,
            'active' => $active,
            'couriers' => $couriers,
        ];
    }

    /**
     * @param  Collection<int, User>  $free
     * @param  Collection<int, CourierPresence>  $presences
     * @param  array<int, array<string, int|null>>  $stats
     * @return array<string, mixed>
     */
    private function waitingRow(Delivery $delivery, Collection $free, Collection $presences, array $stats, ?int $limit): array
    {
        $order = $delivery->order;
        $store = $order->store;
        $minutes = (int) $delivery->created_at->diffInMinutes(now());
        $isCash = $order->payment_method === PaymentMethod::Cash;
        $hasStore = $store->latitude !== null && $store->longitude !== null;

        $options = [];

        foreach ($free as $courier) {
            $p = $presences->get($courier->id);
            $km = $hasStore && $p?->latitude !== null
                ? Distance::metres((float) $p->latitude, (float) $p->longitude, (float) $store->latitude, (float) $store->longitude) / 1000
                : null;
            $stat = $this->statFor($stats, $courier->id, $limit);
            $blocked = $isCash && $limit !== null && $limit < $stat['cash_held_minor'] + $order->total_minor;

            $options[] = [
                'id' => $courier->id,
                'name' => $courier->name,
                'km' => $km !== null ? number_format($km, 1, ',', '') : null,
                'label' => $courier->name.($km !== null ? ' · '.number_format($km, 1, ',', '').' km da loja' : ' · sem posição').($blocked ? ' · limite de numerário' : ''),
                'blocked' => $blocked,
                'sort' => $km ?? 9999.0,
                ...$stat,
            ];
        }

        usort($options, fn (array $a, array $b): int => [$a['blocked'], $a['sort']] <=> [$b['blocked'], $b['sort']]);

        return [
            'id' => $delivery->id,
            'number' => $order->number,
            'store' => $store->name,
            'store_address' => $store->address_line,
            'neighborhood' => $order->destination_neighborhood,
            'reference' => $order->destination_reference_point,
            'distance_km' => number_format($order->distance_m / 1000, 1, ',', ''),
            'payment' => $isCash ? 'Numerário' : 'Pago',
            'is_cash' => $isCash,
            'total' => Painel::mt($order->total_minor),
            'courier_fee' => Painel::mt($order->courier_amount_minor),
            'order_status' => Painel::ORDER[$order->status->value],
            'ready' => $order->status === OrderStatus::ReadyForPickup,
            'waiting' => $minutes.' min',
            'minutes' => $minutes,
            'late' => $minutes >= DashboardMetrics::LATE_MINUTES,
            'urgency' => $minutes >= DashboardMetrics::LATE_MINUTES ? 'late' : ($minutes >= self::WARN_MINUTES ? 'warn' : 'ok'),
            'options' => $options,
            'map' => $this->map($order->destination_latitude, $order->destination_longitude, $store->latitude, $store->longitude, $options, $presences),
        ];
    }

    /**
     * @param  Collection<int, DeliveryOffer>  $pending
     * @return array<string, mixed>
     */
    private function offeredRow(Delivery $delivery, Collection $pending): array
    {
        $order = $delivery->order;
        $offer = $pending->firstWhere('delivery_id', $delivery->id);

        return [
            'id' => $delivery->id,
            'number' => $order->number,
            'store' => $order->store->name,
            'neighborhood' => $order->destination_neighborhood,
            'courier' => $offer?->courier->name ?? '—',
            'expires' => $offer?->expires_at?->timezone('Africa/Maputo')->format('H:i:s'),
            'seconds_left' => $offer !== null ? max(0, (int) now()->diffInSeconds($offer->expires_at, false)) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activeRow(Delivery $delivery): array
    {
        $order = $delivery->order;
        $keys = array_keys(self::STAGES);
        $step = array_search($delivery->status->value, $keys, true);
        $since = $delivery->assigned_at ?? $delivery->created_at;

        return [
            'id' => $delivery->id,
            'number' => $order->number,
            'store' => $order->store->name,
            'neighborhood' => $order->destination_neighborhood,
            'courier' => $delivery->courier_id === null ? '—' : $delivery->courier->name,
            'stage' => self::STAGES[$delivery->status->value] ?? $delivery->status->value,
            'step' => $step === false ? 0 : $step + 1,
            'steps' => count($keys),
            'since' => (int) $since->diffInMinutes(now()).' min',
            'payment' => $order->payment_method === PaymentMethod::Cash ? 'Numerário' : 'Pago',
        ];
    }

    /**
     * Avaliação média, entregas de hoje e numerário nas mãos, por entregador, em poucas consultas.
     *
     * @param  list<int>  $courierIds
     * @return array<int, array<string, int|null>>
     */
    private function courierStats(array $courierIds): array
    {
        if ($courierIds === []) {
            return [];
        }

        $ratings = DB::table('ratings')->whereIn('courier_id', $courierIds)->whereNotNull('courier_rating')
            ->selectRaw('courier_id, ROUND(AVG(courier_rating) * 100) AS rating_x100, COUNT(*) AS n')->groupBy('courier_id')->get()->keyBy('courier_id');

        $dayStart = now('Africa/Maputo')->startOfDay()->utc();
        $today = DB::table('deliveries')->whereIn('courier_id', $courierIds)->where('status', DeliveryStatus::Delivered->value)
            ->where('delivered_at', '>=', $dayStart)->selectRaw('courier_id, COUNT(*) AS n')->groupBy('courier_id')->pluck('n', 'courier_id');

        $collected = DB::table('deliveries AS d')->join('orders AS o', 'o.id', '=', 'd.order_id')
            ->whereIn('d.courier_id', $courierIds)->where('d.status', DeliveryStatus::Delivered->value)->where('o.payment_method', PaymentMethod::Cash->value)
            ->selectRaw('d.courier_id, SUM(o.total_minor) AS total')->groupBy('d.courier_id')->pluck('total', 'courier_id');

        $remitted = DB::table('cash_remittances')->whereIn('courier_id', $courierIds)
            ->selectRaw('courier_id, SUM(CASE WHEN reversal_of_id IS NULL THEN amount_minor ELSE -amount_minor END) AS net')->groupBy('courier_id')->pluck('net', 'courier_id');

        $out = [];

        foreach ($courierIds as $id) {
            $out[$id] = [
                'rating_x100' => isset($ratings[$id]) ? (int) $ratings[$id]->rating_x100 : null,
                'deliveries_today' => (int) ($today[$id] ?? 0),
                'cash_held_minor' => (int) ($collected[$id] ?? 0) - (int) ($remitted[$id] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, int|null>>  $stats
     * @return array{rating: string, deliveries_today: int, cash_held_minor: int, cash_held: string, near_limit: bool}
     */
    private function statFor(array $stats, int $courierId, ?int $limit): array
    {
        $s = $stats[$courierId] ?? ['rating_x100' => null, 'deliveries_today' => 0, 'cash_held_minor' => 0];
        $held = (int) $s['cash_held_minor'];

        return [
            'rating' => Painel::rating($s['rating_x100']),
            'deliveries_today' => (int) $s['deliveries_today'],
            'cash_held_minor' => $held,
            'cash_held' => Painel::mt($held),
            'near_limit' => $limit !== null && $limit > 0 && $held * 100 >= $limit * 80,
        ];
    }

    /**
     * Mapa simples (sem fornecedor de mapas): pontos da loja, do destino e dos entregadores livres
     * mais próximos, projectados numa grelha 0–100. Sem coordenadas da loja não há mapa.
     *
     * @param  list<array<string, mixed>>  $options
     * @param  Collection<int, CourierPresence>  $presences
     * @return array{points: list<array<string, mixed>>, scale_km: string}|null
     */
    private function map(mixed $destLat, mixed $destLng, mixed $storeLat, mixed $storeLng, array $options, Collection $presences): ?array
    {
        if ($storeLat === null || $storeLng === null || $destLat === null || $destLng === null) {
            return null;
        }

        $raw = [
            ['type' => 'store', 'lat' => (float) $storeLat, 'lng' => (float) $storeLng, 'label' => 'Loja'],
            ['type' => 'destination', 'lat' => (float) $destLat, 'lng' => (float) $destLng, 'label' => 'Cliente'],
        ];

        $nearest = array_slice(array_values(array_filter($options, fn (array $o): bool => $o['km'] !== null)), 0, 6);

        foreach ($nearest as $o) {
            $p = $presences->get($o['id']);
            $raw[] = ['type' => $o['blocked'] ? 'blocked' : 'courier', 'lat' => (float) $p->latitude, 'lng' => (float) $p->longitude, 'label' => mb_strtoupper(mb_substr($o['name'], 0, 1))];
        }

        $midLat = array_sum(array_column($raw, 'lat')) / count($raw);
        $k = cos(deg2rad($midLat));
        $xs = array_map(fn (array $r): float => $r['lng'] * $k, $raw);
        $ys = array_column($raw, 'lat');
        $spanX = max($xs) - min($xs);
        $spanY = max($ys) - min($ys);
        $span = max($spanX, $spanY, 0.0005);
        $offX = (100 - $spanX / $span * 80) / 2;
        $offY = (100 - $spanY / $span * 80) / 2;

        $points = [];

        foreach ($raw as $i => $r) {
            $points[] = [
                'type' => $r['type'],
                'label' => $r['label'],
                'x' => round($offX + ($xs[$i] - min($xs)) / $span * 80, 1),
                'y' => round($offY + (max($ys) - $r['lat']) / $span * 80, 1),
            ];
        }

        $km = $span / 0.8 * 111.32;

        return ['points' => $points, 'scale_km' => number_format($km, 1, ',', '')];
    }
}
