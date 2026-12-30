<?php

namespace App\Filament\Pages;

use App\Enums\DeliveryStatus;
use App\Enums\PermissionName;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\User;
use App\Services\Delivery\DispatchBoard;
use App\Services\Delivery\DispatchService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;

/**
 * Consola do operador: entregas à espera de entregador (com urgência e mapa), entregadores
 * livres ordenados pela distância à loja, envio da oferta com um clique e entregas em curso.
 * Actualiza sozinha.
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
        $this->send($deliveryId, (int) ($this->choice[$deliveryId] ?? 0));
    }

    /** Oferta com um clique ao entregador sugerido. */
    public function offerTo(int $deliveryId, int $courierId): void
    {
        $this->send($deliveryId, $courierId);
    }

    private function send(int $deliveryId, int $courierId): void
    {
        $operator = auth()->user();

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
     * @return array{summary: array<string, int>, waiting: list<array<string, mixed>>, offered: list<array<string, mixed>>, active: list<array<string, mixed>>, couriers: list<array<string, mixed>>}
     */
    #[Computed]
    public function board(): array
    {
        return app(DispatchBoard::class)->build();
    }
}
