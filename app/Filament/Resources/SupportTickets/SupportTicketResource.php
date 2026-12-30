<?php

namespace App\Filament\Resources\SupportTickets;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Filament\Support\Painel;
use App\Models\SupportTicket;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SupportTicketResource extends ReadOnlyResource
{
    protected static ?string $model = SupportTicket::class;

    protected static ?string $permission = PermissionName::TicketsManage->value;

    protected static ?string $modelLabel = 'pedido de ajuda';

    protected static ?string $pluralModelLabel = 'pedidos de ajuda';

    protected static ?string $navigationLabel = 'Pedidos de ajuda';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pedido de ajuda')->icon('heroicon-o-lifebuoy')->columns(2)->schema([
                TextEntry::make('user.name')->label('Cliente'),
                TextEntry::make('order.number')->label('Pedido')->placeholder('—'),
                TextEntry::make('category')->label('Assunto')->formatStateUsing(fn ($state) => Painel::label($state, Painel::CATEGORY)),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::TICKET))
                    ->color(fn ($state) => Painel::color($state)),
                TextEntry::make('description')->label('O que aconteceu')->columnSpanFull(),
                TextEntry::make('resolution')->label('Resolução')->placeholder('—')->columnSpanFull(),
                TextEntry::make('created_at')->label('Aberto em')->dateTime('d/m/Y H:i'),
                TextEntry::make('resolved_at')->label('Resolvido em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('N.º')->sortable(),
                TextColumn::make('user.name')->label('Cliente')->searchable(),
                TextColumn::make('order.number')->label('Pedido'),
                TextColumn::make('category')->label('Assunto')->formatStateUsing(fn ($state) => Painel::label($state, Painel::CATEGORY)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::TICKET))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('created_at')->label('Aberto em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Estado')->options(Painel::TICKET)])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListSupportTickets::route('/'), 'view' => ViewSupportTicket::route('/{record}')];
    }
}
