<?php

namespace App\Filament\Resources\Users;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Support\Painel;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class UserResource extends ReadOnlyResource
{
    protected static ?string $model = User::class;

    protected static ?string $permission = PermissionName::UsersView->value;

    protected static ?string $modelLabel = 'utilizador';

    protected static ?string $pluralModelLabel = 'utilizadores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Utilizadores';

    protected static string|\UnitEnum|null $navigationGroup = 'Pessoas';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can(PermissionName::UsersUpdate->value) === true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(120),
            TextInput::make('email')->label('Email (login da equipa)')->email()->maxLength(190)
                ->unique(ignoreRecord: true),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Conta')->icon('heroicon-o-user-circle')->columns(2)->schema([
                TextEntry::make('name')->label('Nome'),
                TextEntry::make('phone')->label('Telefone')->placeholder('—'),
                TextEntry::make('email')->label('Email')->placeholder('—'),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::USER))
                    ->color(fn ($state) => Painel::color($state)),
                TextEntry::make('roles.name')->label('Papéis')->badge()->placeholder('—'),
                TextEntry::make('last_login_at')->label('Último acesso')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('created_at')->label('Criada em')->dateTime('d/m/Y H:i'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('phone')->label('Telefone')->searchable(),
                TextColumn::make('email')->label('Email')->searchable()->toggleable(),
                TextColumn::make('roles.name')->label('Papéis')->badge(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::USER))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('last_login_at')->label('Último acesso')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(Painel::USER),
                SelectFilter::make('roles')->label('Papel')->relationship('roles', 'name'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
