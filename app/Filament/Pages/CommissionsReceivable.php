<?php

namespace App\Filament\Pages;

use App\Enums\PermissionName;
use App\Exceptions\ApiException;
use App\Filament\Support\Painel;
use App\Models\CommissionPayment;
use App\Models\CommissionStoreRow;
use App\Models\Store;
use App\Models\User;
use App\Services\Commissions\CommissionReceivableService;
use App\Support\DecimalInput;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comissões que as lojas devem à Yafika nos pedidos de pagamento directo:
 * o que é devido, o que já foi pago e o saldo em aberto, loja a loja.
 */
class CommissionsReceivable extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.commissions-receivable';

    protected static ?string $title = 'Comissões a receber';

    protected static ?string $navigationLabel = 'Comissões a receber';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|\UnitEnum|null $navigationGroup = 'Dinheiro';

    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(PermissionName::SettlementsManage->value) === true;
    }

    public function getSubheading(): ?string
    {
        return 'Nos pedidos de pagamento directo a loja recebe o dinheiro todo do cliente e deve a comissão à Yafika.';
    }

    /**
     * @return array{due_minor: int, received_minor: int, balance_minor: int, stores_owing: int}
     */
    #[Computed]
    public function totals(): array
    {
        return app(CommissionReceivableService::class)->totals($this->periodFrom(), $this->periodUntil());
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(CommissionReceivableService::class)->storesQuery($this->periodFrom(), $this->periodUntil()))
            ->columns([
                TextColumn::make('name')->label('Loja')->searchable()->sortable(),
                TextColumn::make('orders_count')->label('Pedidos')->sortable()->alignEnd(),
                TextColumn::make('sales_minor')->label('Vendas (produtos)')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('due_minor')->label('Comissão devida')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('received_minor')->label('Recebido')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => Painel::mt((int) $state)),
                TextColumn::make('balance_minor')->label('Saldo em aberto')->sortable()->alignEnd()->weight('bold')
                    ->color(fn ($state) => (int) $state > 0 ? 'danger' : 'success')
                    ->formatStateUsing(fn ($state) => Painel::mt((int) $state))
                    ->tooltip('Tudo o que a loja deve, de sempre até hoje (não depende do período).'),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Período')
                    ->schema([
                        DatePicker::make('from')->label('De')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('Até')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    // O período entra nas colunas, não numa condição: ver periodFrom() e periodUntil().
                    ->query(fn (Builder $query): Builder => $query)
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = 'Desde '.CarbonImmutable::parse($data['from'])->format('d/m/Y');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = 'Até '.CarbonImmutable::parse($data['until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),
                Filter::make('owing')
                    ->label('Só lojas com saldo em aberto')
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->where('balance_minor', '>', 0)),
            ])
            ->recordActions([
                $this->registerAction(),
                $this->reverseAction(),
                $this->detailAction(),
            ])
            ->defaultSort('balance_minor', 'desc')
            ->emptyStateHeading('Nada a receber')
            ->emptyStateDescription('Ainda não há pedidos de pagamento directo concluídos, ou todas as lojas estão em dia.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar para Excel (CSV)')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    private function registerAction(): Action
    {
        return Action::make('register')
            ->label('Registar recebimento')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (CommissionStoreRow $record): bool => (int) $record->balance_minor > 0)
            ->modalHeading(fn (CommissionStoreRow $record): string => 'Recebimento de '.$record->name)
            ->modalWidth('lg')
            ->schema([
                TextInput::make('amount')
                    ->label('Valor recebido (MT)')
                    ->required()
                    ->default(fn (CommissionStoreRow $record): string => DecimalInput::fromScaled((int) $record->balance_minor, 2))
                    ->helperText(fn (CommissionStoreRow $record): string => 'Saldo em aberto: '.Painel::mt((int) $record->balance_minor).'. Pode registar só uma parte.'),
                DatePicker::make('paid_at')->label('Data do pagamento')->native(false)->displayFormat('d/m/Y')
                    ->default(now())->maxDate(now())->required(),
                Select::make('method')->label('Como a loja pagou')->options(CommissionPayment::METHODS)->required(),
                TextInput::make('reference')->label('Referência (M-Pesa ou transferência)')->maxLength(80),
                Textarea::make('note')->label('Nota')->maxLength(300),
            ])
            ->action(function (CommissionStoreRow $record, array $data): void {
                $admin = auth()->user();

                if (! $admin instanceof User) {
                    return;
                }

                try {
                    app(CommissionReceivableService::class)->register(
                        $admin,
                        $record,
                        DecimalInput::toScaled((string) $data['amount'], 2),
                        $this->paidAt((string) $data['paid_at']),
                        (string) $data['method'],
                        $data['reference'] ?? null,
                        $data['note'] ?? null,
                    );
                } catch (InvalidArgumentException|ApiException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Recebimento registado.')->success()->send();
            });
    }

    private function reverseAction(): Action
    {
        return Action::make('reverse')
            ->label('Estornar recebimento')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (CommissionStoreRow $record): bool => $this->reversiblePayments($record)->isNotEmpty())
            ->modalHeading(fn (CommissionStoreRow $record): string => 'Estornar um recebimento de '.$record->name)
            ->modalDescription('Use só se o recebimento foi registado por engano. O registo original fica guardado e o estorno aparece ao lado.')
            ->schema([
                Select::make('payment_id')->label('Recebimento')->required()
                    ->options(fn (CommissionStoreRow $record): array => $this->reversiblePayments($record)
                        ->mapWithKeys(fn (CommissionPayment $p): array => [
                            $p->id => $p->paid_at->setTimezone('Africa/Maputo')->format('d/m/Y').' · '.Painel::mt($p->amount_minor).' · '.($p->reference ?? CommissionPayment::METHODS[$p->method]),
                        ])->all()),
                Textarea::make('reason')->label('Motivo')->required()->maxLength(250),
            ])
            ->action(function (CommissionStoreRow $record, array $data): void {
                $admin = auth()->user();
                $payment = CommissionPayment::query()->where('store_id', $record->id)->find((int) $data['payment_id']);

                if (! $admin instanceof User || $payment === null) {
                    return;
                }

                try {
                    app(CommissionReceivableService::class)->reverse($admin, $payment, (string) $data['reason']);
                } catch (ApiException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Recebimento estornado.')->success()->send();
            });
    }

    private function detailAction(): Action
    {
        return Action::make('detail')
            ->label('Ver detalhe')
            ->icon('heroicon-o-eye')
            ->slideOver()
            ->modalHeading(fn (CommissionStoreRow $record): string => 'Comissões de '.$record->name)
            ->modalContent(fn (CommissionStoreRow $record) => view('filament.pages.commission-detail', [
                'store' => $record,
                'orders' => app(CommissionReceivableService::class)->dueOrders()
                    ->where('orders.store_id', $record->id)->orderByDesc('orders.completed_at')->limit(50)->get(),
                'payments' => CommissionPayment::query()->where('store_id', $record->id)->orderByDesc('id')->limit(50)->get(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fechar');
    }

    /**
     * @return \Illuminate\Support\Collection<int, CommissionPayment>
     */
    private function reversiblePayments(Store $store): \Illuminate\Support\Collection
    {
        return CommissionPayment::query()
            ->where('store_id', $store->id)
            ->where('kind', CommissionPayment::KIND_PAYMENT)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('commission_payments as r')->whereColumn('r.reverses_id', 'commission_payments.id'))
            ->orderByDesc('id')
            ->get();
    }

    /** O dia escolhido, até agora se for hoje (um pagamento não fica no futuro). */
    private function paidAt(string $date): CarbonImmutable
    {
        $at = CarbonImmutable::parse($date, 'Africa/Maputo')->endOfDay();

        return $at->isFuture() ? CarbonImmutable::now() : $at;
    }

    private function periodFrom(): ?string
    {
        $value = $this->tableFilters['period']['from'] ?? null;

        return filled($value) ? (string) $value : null;
    }

    private function periodUntil(): ?string
    {
        $value = $this->tableFilters['period']['until'] ?? null;

        return filled($value) ? (string) $value : null;
    }

    private function exportCsv(): StreamedResponse
    {
        $rows = $this->getFilteredSortedTableQuery()->get();
        $mt = fn (int $minor): string => DecimalInput::fromScaled($minor, 2);

        return response()->streamDownload(function () use ($rows, $mt): void {
            $out = fopen('php://output', 'w');
            // BOM e ponto e vírgula: o Excel em português abre as colunas e os acentos certos.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Loja', 'Pedidos', 'Vendas (MT)', 'Comissão devida (MT)', 'Recebido (MT)', 'Saldo em aberto (MT)'], ';');

            foreach ($rows as $row) {
                if (! $row instanceof CommissionStoreRow) {
                    continue;
                }

                fputcsv($out, [
                    $row->name,
                    (int) $row->orders_count,
                    $mt((int) $row->sales_minor),
                    $mt((int) $row->due_minor),
                    $mt((int) $row->received_minor),
                    $mt((int) $row->balance_minor),
                ], ';');
            }

            fclose($out);
        }, 'comissoes-a-receber-'.now('Africa/Maputo')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
