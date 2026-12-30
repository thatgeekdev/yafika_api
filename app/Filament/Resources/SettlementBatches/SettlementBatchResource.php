<?php

namespace App\Filament\Resources\SettlementBatches;

use App\Enums\PermissionName;
use App\Filament\Resources\ReadOnlyResource;
use App\Filament\Resources\SettlementBatches\Pages\ListSettlementBatches;
use App\Filament\Resources\SettlementBatches\Pages\ViewSettlementBatch;
use App\Filament\Support\HtmlTable;
use App\Filament\Support\Painel;
use App\Models\SettlementBatch;
use App\Models\SettlementLine;
use App\Models\Store;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class SettlementBatchResource extends ReadOnlyResource
{
    protected static ?string $model = SettlementBatch::class;

    protected static ?string $permission = PermissionName::SettlementsManage->value;

    protected static ?string $modelLabel = 'liquidação';

    protected static ?string $pluralModelLabel = 'liquidações';

    protected static ?string $navigationLabel = 'Liquidações';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|\UnitEnum|null $navigationGroup = 'Dinheiro';

    public const KIND = ['store' => 'Lojas', 'courier' => 'Entregadores'];

    public const STATUS = ['generated' => 'Por pagar', 'paid' => 'Paga'];

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Liquidação')->icon('heroicon-o-calculator')->columns(3)->schema([
                TextEntry::make('kind')->label('Tipo')->formatStateUsing(fn ($state) => Painel::label($state, self::KIND)),
                TextEntry::make('period_start')->label('De')->date('d/m/Y'),
                TextEntry::make('period_end')->label('Até')->date('d/m/Y'),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, self::STATUS))
                    ->color(fn ($state) => $state === 'paid' ? 'success' : 'warning'),
                TextEntry::make('generated_at')->label('Gerada em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('paid_at')->label('Paga em')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('payment_reference')->label('Referência do pagamento')->placeholder('—'),
            ]),
            Section::make('O que pagar a cada conta')->icon('heroicon-o-banknotes')->schema([
                TextEntry::make('lines_table')->hiddenLabel()->html()->state(fn (SettlementBatch $record): HtmlString => self::linesTable($record)),
            ]),
        ]);
    }

    public static function linesTable(SettlementBatch $batch): HtmlString
    {
        $lines = $batch->lines()->get();
        $isStore = $batch->kind === 'store';

        $names = $isStore
            ? Store::query()->whereIn('id', $lines->pluck('account_id'))->pluck('name', 'id')
            : User::query()->whereIn('id', $lines->pluck('account_id'))->pluck('name', 'id');

        $rows = $lines->map(fn (SettlementLine $l): array => [
            (string) ($names[$l->account_id] ?? ($isStore ? 'Loja' : 'Entregador').' #'.$l->account_id),
            (string) $l->orders_count,
            Painel::mt($l->sales_minor),
            Painel::mt($l->commission_minor),
            Painel::mt($l->gross_minor),
            Painel::mt($l->cash_deducted_minor),
            Painel::mt($l->net_minor),
        ])->all();

        $sum = fn (string $f): int => (int) $lines->sum($f);

        return HtmlTable::render(
            [['label' => $isStore ? 'Loja' : 'Entregador'], ['label' => 'Pedidos', 'num' => true], ['label' => 'Vendas', 'num' => true], ['label' => 'Comissão', 'num' => true], ['label' => 'Valor bruto', 'num' => true], ['label' => 'Numerário descontado', 'num' => true], ['label' => 'A pagar', 'num' => true]],
            $rows,
            $lines->count() > 1 ? ['Total', (string) $sum('orders_count'), Painel::mt($sum('sales_minor')), Painel::mt($sum('commission_minor')), Painel::mt($sum('gross_minor')), Painel::mt($sum('cash_deducted_minor')), Painel::mt($sum('net_minor'))] : null,
            'Este lote não tem linhas.',
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('lines')->withSum('lines', 'net_minor'))
            ->columns([
                TextColumn::make('kind')->label('Tipo')->formatStateUsing(fn ($state) => Painel::label($state, self::KIND)),
                TextColumn::make('period_start')->label('De')->date('d/m/Y')->sortable(),
                TextColumn::make('period_end')->label('Até')->date('d/m/Y')->sortable(),
                TextColumn::make('lines_count')->label('Contas')->alignEnd(),
                TextColumn::make('lines_sum_net_minor')->label('A pagar')->alignEnd()->weight('bold')->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => Painel::label($state, self::STATUS))
                    ->color(fn ($state) => $state === 'paid' ? 'success' : 'warning'),
                TextColumn::make('paid_at')->label('Paga em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListSettlementBatches::route('/'), 'view' => ViewSettlementBatch::route('/{record}')];
    }
}
