<?php

namespace App\Filament\Resources\Orders;

use App\Enums\PermissionName;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Support\DashboardScope;
use App\Filament\Support\OrderPanel;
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
use Illuminate\Support\HtmlString;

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
            Section::make('Pedido')->icon('heroicon-o-clipboard-document-list')->columns(3)->schema([
                TextEntry::make('number')->label('Número'),
                TextEntry::make('store.name')->label('Loja'),
                TextEntry::make('customer.name')->label('Cliente'),
                $status('status', 'Estado do pedido', Painel::ORDER),
                $status('payment_status', 'Pagamento', Painel::PAYMENT),
                TextEntry::make('payment_method')->label('Forma de pagamento')->formatStateUsing(fn ($state) => OrderPanel::METHOD[$state instanceof BackedEnum ? $state->value : (string) $state] ?? (string) $state),
                TextEntry::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i'),
                TextEntry::make('completed_at')->label('Entregue em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('cancelled_at')->label('Cancelado em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ]),
            Section::make('Valores')->icon('heroicon-o-banknotes')->schema([
                TextEntry::make('values')->hiddenLabel()->html()
                    ->state(fn (Order $record): HtmlString => OrderPanel::values($record, DashboardScope::canSeeMoney(DashboardScope::ADMIN))),
            ]),
            PaymentSplit::section(),
            Section::make('Itens')->icon('heroicon-o-shopping-bag')->schema([
                TextEntry::make('items_table')->hiddenLabel()->html()->state(fn (Order $record): HtmlString => OrderPanel::items($record)),
            ]),
            Section::make('Entrega')->icon('heroicon-o-truck')->columns(2)->schema([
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
            ->modifyQueryUsing(fn ($query) => $query->with(['store', 'customer', 'paymentParts']))
            ->columns([
                TextColumn::make('number')->label('Número')->searchable()->sortable(),
                TextColumn::make('store.name')->label('Loja')->searchable(),
                TextColumn::make('customer.name')->label('Cliente')->searchable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::ORDER))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('payment_method')->label('Forma')
                    ->formatStateUsing(fn ($state) => OrderPanel::METHOD[$state instanceof BackedEnum ? $state->value : (string) $state] ?? (string) $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('pay_state')->label('Pagamento')->badge()
                    ->state(fn (Order $record): string => PaymentSplit::listState($record))
                    ->formatStateUsing(fn ($state) => PaymentSplit::listLabel((string) $state))
                    ->color(fn ($state) => PaymentSplit::listColor((string) $state)),
                TextColumn::make('items_subtotal_minor')->label('Produtos (loja)')->alignEnd()->formatStateUsing(fn ($state) => Painel::mt((int) $state))->sortable(),
                TextColumn::make('delivery_fee_minor')->label('Entrega (entregador)')->alignEnd()->formatStateUsing(fn ($state) => Painel::mt((int) $state))->sortable(),
                TextColumn::make('total_minor')->label('Total')->alignEnd()->weight('bold')->formatStateUsing(fn ($state) => Painel::mt((int) $state))->sortable(),
                TextColumn::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(Painel::ORDER),
                SelectFilter::make('payment_method')->label('Forma de pagamento')->options(OrderPanel::METHOD),
                SelectFilter::make('store_id')->label('Loja')->relationship('store', 'name')->searchable()->preload(),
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
