<?php

namespace App\Filament\Parceiro\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Parceiro\Resources\Orders\Pages\ListOrders;
use App\Filament\Parceiro\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\DashboardScope;
use App\Filament\Support\OrderPanel;
use App\Filament\Support\Painel;
use App\Filament\Support\PaymentSplit;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Fila de pedidos da loja. A loja só muda o estado (aceitar, rejeitar, preparar,
 * pronto) pelas acções da página do pedido, que usam as mesmas regras da API.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?string $navigationLabel = 'Pedidos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $recordTitleAttribute = 'number';

    /**
     * A policy da API diz que o pedido é do cliente. Aqui o isolamento é o da loja
     * (o painel só devolve pedidos da loja activa) e a acção é validada em 'partnerAct'.
     */
    public static function getAuthorizationResponse(string|\UnitEnum $action, ?Model $record = null): Response
    {
        return Response::allow();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = Order::query()
            ->where('store_id', \Filament\Facades\Filament::getTenant()?->getKey())
            ->where('status', OrderStatus::PendingPartner->value)
            ->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pedido')->icon('heroicon-o-clipboard-document-list')->columns(3)->schema([
                TextEntry::make('number')->label('Número'),
                TextEntry::make('customer.name')->label('Cliente'),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::ORDER))
                    ->color(fn ($state) => Painel::color($state)),
                TextEntry::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i'),
                TextEntry::make('estimated_prep_minutes')->label('Preparação (min)')->placeholder('—'),
                TextEntry::make('payment_method')->label('Forma de pagamento')
                    ->formatStateUsing(fn ($state) => OrderPanel::METHOD[$state instanceof BackedEnum ? $state->value : (string) $state] ?? (string) $state),
                TextEntry::make('customer_notes')->label('Nota do cliente')->placeholder('—')->columnSpanFull(),
            ]),
            PaymentSplit::section(),
            Section::make('Itens')->icon('heroicon-o-shopping-bag')->schema([
                TextEntry::make('items_table')->hiddenLabel()->html()->state(fn (Order $record): HtmlString => OrderPanel::items($record)),
            ]),
            Section::make('O que recebe')->icon('heroicon-o-wallet')
                ->description('Os produtos são seus; a entrega é do entregador e não entra nas suas contas.')
                ->schema([
                    TextEntry::make('store_money')->hiddenLabel()->html()->state(fn (Order $record): HtmlString => OrderPanel::storeMoney($record, DashboardScope::canSeeMoney(DashboardScope::STORE))),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'paymentParts']))
            ->columns([
                TextColumn::make('number')->label('Número')->searchable(),
                TextColumn::make('customer.name')->label('Cliente'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::ORDER))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('pay_state')->label('Pagamento')->badge()
                    ->state(fn (Order $record): string => PaymentSplit::listState($record))
                    ->formatStateUsing(fn ($state) => PaymentSplit::listLabel((string) $state))
                    ->color(fn ($state) => PaymentSplit::listColor((string) $state)),
                TextColumn::make('items_subtotal_minor')->label('Produtos')->alignEnd()->weight('bold')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('placed_at')->label('Feito em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(Painel::ORDER)
                    ->default(OrderStatus::PendingPartner->value),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('placed_at')
            ->poll('10s');
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/'), 'view' => ViewOrder::route('/{record}')];
    }
}
