<?php

namespace App\Filament\Resources\Stores\RelationManagers;

use App\Enums\StoreMemberRole;
use App\Models\Store;
use App\Models\StoreMember;
use App\Services\Admin\StoreMemberService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Quem gere a loja em /parceiro. Liga contas que já existem na app: não cria
 * contas nem palavras-passe.
 */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'Quem gere esta loja';

    public static function canViewForRecord(Model $ownerRecord, string $pageName): bool
    {
        return $ownerRecord instanceof Store;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Nome'),
                TextColumn::make('user.phone')->label('Telefone'),
                TextColumn::make('user.email')->label('E-mail (login)')->placeholder('—'),
                TextColumn::make('role')->label('Papel')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof StoreMemberRole ? $state->label() : (string) $state),
            ])
            ->headerActions([
                Action::make('add')
                    ->label('Adicionar pessoa')
                    ->icon('heroicon-o-user-plus')
                    ->modalDescription('A pessoa tem de ter criado conta na app Yafika e ter e-mail definido em Pessoas → Utilizadores. Esse e-mail e a palavra-passe da app servem para entrar em /parceiro.')
                    ->schema([
                        TextInput::make('phone')->label('Telefone da conta')->tel()->required()->maxLength(20),
                        Select::make('role')->label('Papel')
                            ->options(collect(StoreMemberRole::cases())->mapWithKeys(fn (StoreMemberRole $r) => [$r->value => $r->label()])->all())
                            ->default(StoreMemberRole::Owner->value)->required(),
                    ])
                    ->action(function (array $data): void {
                        $store = $this->getOwnerRecord();

                        try {
                            if (! $store instanceof Store) {
                                throw new InvalidArgumentException('Loja inválida.');
                            }

                            app(StoreMemberService::class)->add(
                                $store,
                                (string) $data['phone'],
                                StoreMemberRole::from($data['role']),
                                auth()->user(),
                            );
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Pessoa adicionada à loja.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('role')
                    ->label('Mudar papel')
                    ->icon('heroicon-o-arrows-right-left')
                    ->schema([
                        Select::make('role')->label('Papel')
                            ->options(collect(StoreMemberRole::cases())->mapWithKeys(fn (StoreMemberRole $r) => [$r->value => $r->label()])->all())
                            ->required(),
                    ])
                    ->fillForm(fn (StoreMember $record): array => ['role' => $record->role->value])
                    ->action(function (StoreMember $record, array $data): void {
                        try {
                            app(StoreMemberService::class)->changeRole($record, StoreMemberRole::from($data['role']), auth()->user());
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Papel actualizado.')->success()->send();
                    }),
                Action::make('remove')
                    ->label('Remover')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('A pessoa deixa de ver esta loja em /parceiro. A conta de cliente mantém-se.')
                    ->action(function (StoreMember $record): void {
                        try {
                            app(StoreMemberService::class)->remove($record, auth()->user());
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Pessoa removida da loja.')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Ninguém gere esta loja ainda')
            ->emptyStateDescription('Adicione o dono para ele conseguir entrar em /parceiro.');
    }
}
