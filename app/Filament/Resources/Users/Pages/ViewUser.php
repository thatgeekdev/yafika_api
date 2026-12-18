<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\Admin\AccountStatusService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('suspend')
                ->label('Suspender')
                ->color('danger')
                ->icon('heroicon-o-no-symbol')
                ->visible(fn (User $record) => $record->status === UserStatus::Active && $this->canSuspend($record))
                ->modalHeading('Suspender esta conta?')
                ->modalDescription('A pessoa fica sem acesso e é desligada de todos os dispositivos.')
                ->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(500)])
                ->action(fn (User $record, array $data) => $this->change(fn () => app(AccountStatusService::class)
                    ->suspend($record, auth()->user(), $data['reason']), 'Conta suspensa.')),
            Action::make('reactivate')
                ->label('Reactivar')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->visible(fn (User $record) => $record->status === UserStatus::Suspended && $this->canSuspend($record))
                ->requiresConfirmation()
                ->action(fn (User $record) => $this->change(fn () => app(AccountStatusService::class)
                    ->reactivate($record, auth()->user()), 'Conta reactivada.')),
        ];
    }

    private function canSuspend(User $record): bool
    {
        $me = auth()->user();

        return $me !== null && $me->can(PermissionName::UsersSuspend->value) && ! $record->is($me);
    }

    private function change(callable $do, string $done): void
    {
        try {
            $do();
        } catch (AuthorizationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->record->refresh();
        Notification::make()->title($done)->success()->send();
    }
}
