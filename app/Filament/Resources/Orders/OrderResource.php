<?php

namespace App\Filament\Resources\Orders;

use App\Enums\PermissionName;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Support\Painel;
use App\Filament\Support\PaymentSplit;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrderResource extends ReadOnlyResource
{
    protected static ?string $model = Order::class;

    protected static ?string $permission = PermissionName::OrdersMonitor->value;

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?string $navigationLabel = 'Pedidos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|\UnitEnum|null $navigationGroup = 'Operação';

    protected static ?string $recordTitleAttribute = 'number';

    public static function infolist(Schema $schema): Schema
    {
        $status = fn (string $name, string $label, array $map) => TextEntry::make($name)->label($label)->badge()
            ->formatStateUsing(fn ($state) => Painel::label($state, $map))
            ->color(fn ($state) => Painel::color($state));

        return $schema->components([
            Section::make('Pedido')->columns(3)->schema([
                TextEntry::make('number')->label('Número'),
                TextEntry::make('store.name')->label('Loja'),
                TextEntry::make('customer.name')->label('Cliente'),
                $status('status', 'Estado do pedido', Painel::ORDER),
                $status('payment_status', 'Pagamento', Painel::PAYMENT),
                TextEntry::make('payment_method')->label('Método')->formatStateUsing(fn ($s) => match ($s instanceof BackedEnum ? $s->value : $s) {
                    'direct' => 'Directo (loja + entregador)',
                    'cash' => 'Numerário',
                    'mpesa' => 'M-Pesa',
                    default => (string) $s,
                }),
                TextEntry::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i'),
                TextEntry::make('completed_at')->label('Entregue em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('cancelled_at')->label('Cancelado em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ]),
            Section::make('Valores')->columns(3)->schema([
                TextEntry::make('items_subtotal_minor')->label('Produtos')->formatStateUsing(fn ($s) => Painel::mt((int) $s)),
                TextEntry::make('delivery_fee_minor')->label('Entrega')->formatStateUsing(fn ($s) => Painel::mt((int) $s)),
                TextEntry::make('total_minor')->label('Total')->weight('bold')->formatStateUsing(fn ($s) => Painel::mt((int) $s)),
                TextEntry::make('commission_minor')->label('Comissão da Yafika')->formatStateUsing(fn ($s) => Painel::mt($s === null ? null : (int) $s)),
                TextEntry::make('store_amount_minor')->label('Para a loja')->formatStateUsing(fn ($s) => Painel::mt($s === null ? null : (int) $s)),
                TextEntry::make('courier_amount_minor')->label('Para o entregador')->formatStateUsing(fn ($s) => Painel::mt($s === null ? null : (int) $s)),
            ]),
            PaymentSplit::section(),
            Section::make('Entrega')->columns(2)->schema([
                TextEntry::make('destination_neighborhood')->label('Bairro')->placeholder('—'),
                TextEntry::make('destination_reference_point')->label('Ponto de referência')->placeholder('—'),
                TextEntry::make('destination_instructions')->label('Instruções')->placeholder('—'),
                TextEntry::make('customer_notes')->label('Nota para a loja')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Número')->searchable()->sortable(),
                TextColumn::make('store.name')->label('Loja')->searchable(),
                TextColumn::make('customer.name')->label('Cliente')->searchable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::ORDER))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('payment_status')->label('Pagamento')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::PAYMENT))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('total_minor')->label('Total')->formatStateUsing(fn ($s) => Painel::mt((int) $s))->sortable(),
                TextColumn::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(Painel::ORDER),
                SelectFilter::make('payment_status')->label('Pagamento')->options(Painel::PAYMENT),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc')
            ->poll('15s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
