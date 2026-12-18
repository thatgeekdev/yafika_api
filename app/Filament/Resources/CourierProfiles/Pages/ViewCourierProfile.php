<?php

namespace App\Filament\Resources\CourierProfiles\Pages;

use App\Enums\CourierStatus;
use App\Enums\PermissionName;
use App\Exceptions\ApiException;
use App\Filament\Resources\CourierProfiles\CourierProfileResource;
use App\Models\CourierProfile;
use App\Services\Admin\CourierApprovalService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;

class ViewCourierProfile extends ViewRecord
{
    protected static string $resource = CourierProfileResource::class;

    protected function getHeaderActions(): array
    {
        $pending = fn (CourierProfile $record) => $record->status === CourierStatus::Pending
            && auth()->user()?->can(PermissionName::CouriersApprove->value) === true;

        return [
            Action::make('approve')
                ->label('Aprovar')
                ->color('success')
                ->icon('heroicon-o-check')
                ->visible($pending)
                ->requiresConfirmation()
                ->modalDescription('O entregador passa a poder receber entregas.')
                ->action(fn (CourierProfile $record) => $this->decide(
                    fn () => app(CourierApprovalService::class)->approve($record, auth()->user()),
                    'Entregador aprovado.',
                )),
            Action::make('reject')
                ->label('Rejeitar')
                ->color('danger')
                ->icon('heroicon-o-x-mark')
                ->visible($pending)
                ->schema([Textarea::make('reason')->label('Motivo (a pessoa vê-o)')->required()->maxLength(500)])
                ->action(fn (CourierProfile $record, array $data) => $this->decide(
                    fn () => app(CourierApprovalService::class)->reject($record, auth()->user(), $data['reason']),
                    'Candidatura rejeitada.',
                )),
        ];
    }

    private function decide(callable $do, string $done): void
    {
        try {
            $do();
        } catch (AuthorizationException|ApiException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->record->refresh();
        Notification::make()->title($done)->success()->send();
    }
}
