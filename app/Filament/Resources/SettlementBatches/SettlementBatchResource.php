<?php

namespace App\Filament\Resources\SettlementBatches;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\SettlementBatches\Pages\ListSettlementBatches;
use App\Filament\Resources\SettlementBatches\Pages\ViewSettlementBatch;
use App\Models\SettlementBatch;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SettlementBatchResource extends ReadOnlyResource
{
    protected static ?string $model = SettlementBatch::class;

    protected static ?string $permission = PermissionName::SettlementsManage->value;

    protected static ?string $modelLabel = 'liquidação';

    protected static ?string $pluralModelLabel = 'liquidações';

    protected static ?string $navigationLabel = 'Liquidações';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|\UnitEnum|null $navigationGroup = 'Dinheiro';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Liquidação')->columns(3)->schema([
                TextEntry::make('kind')->label('Tipo')->formatStateUsing(fn ($s) => $s instanceof BackedEnum ? $s->value : $s),
                TextEntry::make('period_start')->label('De')->date('d/m/Y'),
                TextEntry::make('period_end')->label('Até')->date('d/m/Y'),
                TextEntry::make('status')->label('Estado')->badge()->formatStateUsing(fn ($s) => $s instanceof BackedEnum ? $s->value : $s),
                TextEntry::make('generated_at')->label('Gerada em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('paid_at')->label('Paga em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('payment_reference')->label('Referência do pagamento')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('kind')->label('Tipo')->formatStateUsing(fn ($s) => $s instanceof BackedEnum ? $s->value : $s),
                TextColumn::make('period_start')->label('De')->date('d/m/Y')->sortable(),
                TextColumn::make('period_end')->label('Até')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn ($s) => $s instanceof BackedEnum ? $s->value : $s),
                TextColumn::make('paid_at')->label('Paga em')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListSettlementBatches::route('/'), 'view' => ViewSettlementBatch::route('/{record}')];
    }
}
