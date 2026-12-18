<?php

namespace App\Filament\Parceiro\Resources\Orders\Pages;

use App\Enums\OrderActor;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Filament\Parceiro\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Orders\OrderTransitionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        $when = fn (OrderStatus $status) => fn (Order $record) => $record->status === $status;

        return [
            Action::make('accept')->label('Aceitar')->color('success')->icon('heroicon-o-check')
                ->visible($when(OrderStatus::PendingPartner))
                ->schema([TextInput::make('minutes')->label('Tempo de preparação (minutos)')->numeric()->minValue(1)->maxValue(240)->required()])
                ->action(fn (Order $record, array $data) => $this->move($record, OrderStatus::Accepted, null, ['estimated_prep_minutes' => (int) $data['minutes']], 'Pedido aceite.')),
            Action::make('reject')->label('Rejeitar')->color('danger')->icon('heroicon-o-x-mark')
                ->visible($when(OrderStatus::PendingPartner))
                ->schema([Textarea::make('reason')->label('Motivo (o cliente vê-o)')->required()->minLength(3)->maxLength(300)])
                ->action(fn (Order $record, array $data) => $this->move($record, OrderStatus::Rejected, $data['reason'], [], 'Pedido rejeitado.')),
            Action::make('preparing')->label('Em preparação')->color('warning')->icon('heroicon-o-fire')
                ->visible($when(OrderStatus::Accepted))
                ->action(fn (Order $record) => $this->move($record, OrderStatus::Preparing, null, [], 'Pedido em preparação.')),
            Action::make('ready')->label('Pronto para recolha')->color('success')->icon('heroicon-o-shopping-bag')
                ->visible($when(OrderStatus::Preparing))
                ->action(fn (Order $record) => $this->move($record, OrderStatus::ReadyForPickup, null, [], 'Pedido pronto.')),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function move(Order $order, OrderStatus $to, ?string $reason, array $attributes, string $done): void
    {
        try {
            Gate::forUser(auth()->user())->authorize('partnerAct', $order);
            app(OrderTransitionService::class)->transition($order, $to, OrderActor::Partner, auth()->user(), $reason, $attributes);
        } catch (AuthorizationException|ApiException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->record->refresh();
        Notification::make()->title($done)->success()->send();
    }
}
