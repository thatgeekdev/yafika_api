<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PermissionName;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Support\OrderPanel;
use App\Filament\Support\Painel;
use App\Models\Payment;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PaymentResource extends ReadOnlyResource
{
    protected static ?string $model = Payment::class;

    protected static ?string $permission = PermissionName::PaymentsRefund->value;

    protected static ?string $modelLabel = 'pagamento';

    protected static ?string $pluralModelLabel = 'pagamentos';

    protected static ?string $navigationLabel = 'Pagamentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Dinheiro';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pagamento')->icon('heroicon-o-credit-card')->columns(3)->schema([
                TextEntry::make('order.number')->label('Pedido'),
                TextEntry::make('amount_minor')->label('Valor')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::PAYMENT))
                    ->color(fn ($state) => Painel::color($state)),
                TextEntry::make('method')->label('Método')->formatStateUsing(fn ($state) => OrderPanel::METHOD[$state instanceof BackedEnum ? $state->value : (string) $state] ?? (string) ($state instanceof BackedEnum ? $state->value : $state)),
                TextEntry::make('provider')->label('Fornecedor')->placeholder('—'),
                TextEntry::make('provider_reference')->label('Referência')->placeholder('—'),
                TextEntry::make('failure_code')->label('Código de falha')->placeholder('—'),
                TextEntry::make('paid_at')->label('Pago em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('created_at')->label('Criado em')->dateTime('d/m/Y H:i'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('order'))
            ->columns([
                TextColumn::make('order.number')->label('Pedido')->searchable(),
                TextColumn::make('amount_minor')->label('Valor')->alignEnd()->formatStateUsing(fn ($state) => Painel::mt((int) $state))->sortable(),
                TextColumn::make('method')->label('Método')->formatStateUsing(fn ($state) => OrderPanel::METHOD[$state instanceof BackedEnum ? $state->value : (string) $state] ?? (string) ($state instanceof BackedEnum ? $state->value : $state)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, Painel::PAYMENT))
                    ->color(fn ($state) => Painel::color($state)),
                TextColumn::make('paid_at')->label('Pago em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Estado')->options(Painel::PAYMENT)])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/'), 'view' => ViewPayment::route('/{record}')];
    }
}
