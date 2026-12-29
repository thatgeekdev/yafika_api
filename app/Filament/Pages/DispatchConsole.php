<?php

namespace App\Filament\Pages;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PermissionName;
use App\Exceptions\ApiException;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use App\Services\Delivery\DispatchService;
use App\Support\Geo\Distance;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;

/**
 * Consola do operador: entregas à espera de entregador, entregadores livres
 * (ordenados pela distância à loja) e o envio da oferta. Actualiza sozinha.
 */
class DispatchConsole extends Page
{
    protected string $view = 'filament.pages.dispatch-console';

    protected static ?string $title = 'Despacho';

    protected static ?string $navigationLabel = 'Despacho';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?int $navigationSort = 10;

    /** @var array<int, int|string|null> entrega => entregador escolhido */
    public array $choice = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(PermissionName::DeliveriesDispatch->value) === true;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Delivery::query()->where('status', DeliveryStatus::Unassigned->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function offer(int $deliveryId): void
    {
        $operator = auth()->user();
        $courierId = (int) ($this->choice[$deliveryId] ?? 0);

        if (! $operator instanceof User || ! static::canAccess()) {
            return;
        }

        if ($courierId === 0) {
            Notification::make()->title('Escolhe primeiro um entregador.')->warning()->send();

            return;
        }

        $delivery = Delivery::query()->find($deliveryId);
        $courier = User::query()->find($courierId);

        if ($delivery === null || $courier === null) {
            Notification::make()->title('Entrega ou entregador já não existe.')->danger()->send();

            return;
        }

        try {
            app(DispatchService::class)->offer($operator, $delivery, $courier);
        } catch (ApiException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        unset($this->choice[$deliveryId]);
        Notification::make()->title('Oferta enviada a '.$courier->name.'.')->success()->send();
    }

    /**
     * @return array{waiting: list<array<string, mixed>>, offered: list<array<string, mixed>>, couriers: list<array<string, mixed>>}
     */
    #[Computed]
    public function board(): array
    {
        $deliveries = Delivery::query()
            ->whereIn('status', [DeliveryStatus::Unassigned->value, DeliveryStatus::Offered->value])
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value]))
            ->with(['order.store'])
            ->orderBy('created_at')
            ->get();

        $presences = CourierPresence::query()->where('is_online', true)->get()->keyBy('user_id');
        $busy = Delivery::query()->whereIn('status', DeliveryStatus::activeValues())->pluck('courier_id')->all();
        $pending = DeliveryOffer::query()
            ->where('status', OfferStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->with('courier')
            ->get();
        $withOffer = $pending->pluck('courier_id')->all();

        $couriers = User::query()
            ->whereIn('id', $presences->keys())
            ->with('courierProfile')
            ->get()
            ->filter(fn (User $u) => $u->canReceiveDeliveries() && ! in_array($u->id, $busy, true) && ! in_array($u->id, $withOffer, true));

        $waiting = [];
        $offered = [];

        foreach ($deliveries as $delivery) {
            $order = $delivery->order;
            $store = $order->store;
            $row = [
                'id' => $delivery->id,
                'number' => $order->number,
                'store' => $store->name,
                'neighborhood' => $order->destination_neighborhood,
                'reference' => $order->destination_reference_point,
                'distance_km' => number_format($order->distance_m / 1000, 1, ',', ''),
                'payment' => $order->payment_method->value === 'cash' ? 'Numerário' : 'Pago',
                'waiting' => $delivery->created_at->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]),
                'late' => $delivery->created_at->lt(now()->subMinutes(10)),
            ];

            if ($delivery->status === DeliveryStatus::Unassigned) {
                $options = [];

                foreach ($couriers as $courier) {
                    $presence = $presences->get($courier->id);
                    $km = $presence?->latitude !== null && $store->latitude !== null
                        ? Distance::metres((float) $presence->latitude, (float) $presence->longitude, (float) $store->latitude, (float) $store->longitude) / 1000
                        : null;
                    $options[] = ['id' => $courier->id, 'label' => $courier->name.($km !== null ? ' · '.number_format($km, 1, ',', '').' km da loja' : ' · sem posição'), 'sort' => $km ?? 9999];
                }

                usort($options, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);
                $row['options'] = $options;
                $waiting[] = $row;
            } else {
                $offer = $pending->firstWhere('delivery_id', $delivery->id);
                $row['courier'] = $offer?->courier->name ?? '—';
                $row['expires'] = $offer?->expires_at?->timezone('Africa/Maputo')->format('H:i:s');
                $offered[] = $row;
            }
        }

        $courierRows = $couriers->map(function (User $c) use ($presences): array {
            $p = $presences->get($c->id);

            return ['name' => $c->name, 'seen' => $p?->located_at?->diffForHumans() ?? 'sem posição'];
        })->values()->all();

        return ['waiting' => $waiting, 'offered' => $offered, 'couriers' => $courierRows];
    }
}
