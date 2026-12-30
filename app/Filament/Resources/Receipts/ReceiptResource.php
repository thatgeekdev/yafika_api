<?php

namespace App\Filament\Resources\Receipts;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Support\Painel;
use App\Models\Receipt;
use App\Services\DirectPayments\ReceiptService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Comprovativos emitidos: para mostrar à loja, ao cliente ou a quem pedir, mais tarde.
 */
class ReceiptResource extends ReadOnlyResource
{
    protected static ?string $model = Receipt::class;

    protected static ?string $permission = PermissionName::OrdersMonitor->value;

    protected static ?string $modelLabel = 'comprovativo';

    protected static ?string $pluralModelLabel = 'comprovativos';

    protected static ?string $navigationLabel = 'Comprovativos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?string $recordTitleAttribute = 'number';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Número')->searchable()->sortable(),
                TextColumn::make('order_number')->label('Pedido')->searchable(),
                TextColumn::make('kind')->label('Parte')->badge()->formatStateUsing(fn ($state) => $state === 'products' ? 'Produtos (loja)' : 'Entrega (entregador)'),
                TextColumn::make('payer_name')->label('Cliente')->searchable(),
                TextColumn::make('payee_name')->label('Recebido por')->searchable(),
                TextColumn::make('amount_minor')->label('Valor')->alignEnd()->weight('bold')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('reference')->label('Referência')->searchable()->placeholder('—'),
                TextColumn::make('issued_at')->label('Emitido em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Parte')->options(['products' => 'Produtos', 'delivery' => 'Entrega']),
            ])
            ->recordActions([
                Action::make('open')->label('Abrir comprovativo')->icon('heroicon-o-document-text')
                    ->url(fn (Receipt $record): string => app(ReceiptService::class)->printUrl($record, 30), shouldOpenInNewTab: true),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListReceipts::route('/')];
    }
}
