<?php

namespace App\Filament\Parceiro\Pages;

use App\Enums\StoreMemberRole;
use App\Filament\Support\Painel;
use App\Models\CommissionPayment;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreMember;
use App\Services\Commissions\CommissionReceivableService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Só para ler: o que a loja deve à Yafika de comissões nos pedidos de pagamento directo,
 * o que já pagou e os pedidos que as geraram. Só o dono da loja vê.
 */
class MyCommissions extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.parceiro.pages.my-commissions';

    protected static ?string $title = 'As minhas comissões';

    protected static ?string $navigationLabel = 'Comissões';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 90;

    public static function canAccess(): bool
    {
        $store = Filament::getTenant();
        $user = auth()->user();

        return $store instanceof Store
            && $user !== null
            && StoreMember::query()
                ->where('store_id', $store->id)
                ->where('user_id', $user->id)
                ->where('role', StoreMemberRole::Owner->value)
                ->exists();
    }

    public function getSubheading(): ?string
    {
        return 'Nos pedidos de pagamento directo recebe o dinheiro dos produtos e deve a comissão à Yafika.';
    }

    /**
     * @return array{due: int, received: int, balance: int}
     */
    #[Computed]
    public function summary(): array
    {
        $service = app(CommissionReceivableService::class);
        $store = $this->store();
        $received = $service->receivedFor($store);

        return [
            'due' => $service->balanceFor($store) + $received,
            'received' => $received,
            'balance' => $service->balanceFor($store),
        ];
    }

    /**
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        return app(CommissionReceivableService::class)->dueOrders()
            ->where('orders.store_id', $this->store()->id)
            ->orderByDesc('orders.completed_at')
            ->limit(30)
            ->get();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CommissionPayment::query()->where('store_id', $this->store()->id))
            ->heading('Pagamentos que fez à Yafika')
            ->columns([
                TextColumn::make('paid_at')->label('Data')->dateTime('d/m/Y H:i', 'Africa/Maputo')->sortable(),
                TextColumn::make('method')->label('Como')->formatStateUsing(fn ($state) => CommissionPayment::METHODS[$state] ?? $state),
                TextColumn::make('reference')->label('Referência')->placeholder('—'),
                TextColumn::make('kind')->label('Tipo')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'reversal' ? 'Estorno' : 'Pagamento')
                    ->color(fn ($state) => $state === 'reversal' ? 'warning' : 'success'),
                TextColumn::make('amount_minor')->label('Valor')->alignEnd()
                    ->formatStateUsing(fn ($state, CommissionPayment $record) => ($record->kind === 'reversal' ? '-' : '').Painel::mt((int) $state)),
            ])
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->emptyStateHeading('Ainda não fez pagamentos de comissão');
    }

    private function store(): Store
    {
        $store = Filament::getTenant();

        abort_unless($store instanceof Store, 404);

        return $store;
    }
}
