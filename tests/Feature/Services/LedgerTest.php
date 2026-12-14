<?php

use App\Exceptions\ApiException;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\User;
use App\Services\Ledger\LedgerPostingService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    // Subtotal 70 000, entrega 15 782 (entregador 12 626), comissão 10 % = 7 000.
    $this->order = Order::factory()->create([
        'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
    ]);
    $this->courier = User::factory()->create();
    $this->ledger = app(LedgerPostingService::class);
});

function net(string $type, ?int $id = null): int
{
    $q = LedgerEntry::query()->where('account_type', $type);
    if ($id !== null) {
        $q->where('account_id', $id);
    }

    return (int) (clone $q)->where('direction', 'credit')->sum('amount_minor') - (int) (clone $q)->where('direction', 'debit')->sum('amount_minor');
}

it('posts a completed order with debits equal to credits', function () {
    $group = $this->ledger->postOrderCompleted($this->order, $this->courier->id);

    $entries = LedgerEntry::query()->where('group_id', $group)->get();

    expect($entries)->toHaveCount(4)
        ->and($entries->where('direction', 'debit')->sum('amount_minor'))->toBe($this->order->total_minor)
        ->and($entries->where('direction', 'credit')->sum('amount_minor'))->toBe($this->order->total_minor)
        ->and(net('customer', $this->order->user_id))->toBe(-85782)
        ->and(net('store', $this->order->store_id))->toBe(63000)
        ->and(net('courier', $this->courier->id))->toBe(12626)
        ->and(net('yafika'))->toBe(7000 + (15782 - 12626))
        ->and($entries->every(fn ($e) => $e->order_id === $this->order->id))->toBeTrue();
});

it('sums to zero across all accounts for the order', function () {
    $this->ledger->postOrderCompleted($this->order, $this->courier->id);

    $sum = LedgerEntry::query()->get()->sum(fn ($e) => $e->direction === 'credit' ? $e->amount_minor : -$e->amount_minor);

    expect($sum)->toBe(0);
});

it('posts a free delivery without a zero-valued line', function () {
    $order = Order::factory()->create([
        'items_subtotal_minor' => 70000, 'delivery_fee_minor' => 0, 'total_minor' => 70000, 'courier_amount_minor' => 0,
        'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
    ]);

    $group = $this->ledger->postOrderCompleted($order);

    expect(LedgerEntry::query()->where('group_id', $group)->pluck('account_type')->sort()->values()->all())->toBe(['customer', 'store', 'yafika']);
});

it('posts an order only once', function () {
    expect($this->ledger->postOrderCompleted($this->order, $this->courier->id))->not->toBeNull()
        ->and($this->ledger->postOrderCompleted($this->order, $this->courier->id))->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(4);
});

it('refuses to post when the commission is not defined or the courier is missing', function () {
    $noCommission = Order::factory()->create();

    expect(fn () => $this->ledger->postOrderCompleted($noCommission, $this->courier->id))->toThrow(ApiException::class)
        ->and(fn () => $this->ledger->postOrderCompleted($this->order))->toThrow(ApiException::class)
        ->and(LedgerEntry::query()->count())->toBe(0);
});

it('corrects with compensating entries, never by editing: net is zero afterwards', function () {
    $this->ledger->postOrderCompleted($this->order, $this->courier->id);
    $reversed = $this->ledger->reverseOrder($this->order, 'Reembolso total');

    expect($reversed)->not->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(8)
        ->and(net('customer', $this->order->user_id))->toBe(0)
        ->and(net('store', $this->order->store_id))->toBe(0)
        ->and(net('courier', $this->courier->id))->toBe(0)
        ->and(net('yafika'))->toBe(0)
        ->and(LedgerEntry::query()->where('entry_type', 'order_completed')->count())->toBe(4);
});

it('reverses once, and only what was posted', function () {
    expect($this->ledger->reverseOrder($this->order, 'nada lançado'))->toBeNull();

    $this->ledger->postOrderCompleted($this->order, $this->courier->id);
    $this->ledger->reverseOrder($this->order, 'x');

    expect($this->ledger->reverseOrder($this->order, 'x'))->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(8);
});

it('has no UPDATE and no DELETE', function () {
    $this->ledger->postOrderCompleted($this->order, $this->courier->id);
    $entry = LedgerEntry::query()->firstOrFail();

    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->where('id', $entry->id)->update(['amount_minor' => 1])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->where('id', $entry->id)->delete()))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $entry->delete()))->toThrow(QueryException::class)
        ->and($entry->fresh()->amount_minor)->toBe($entry->amount_minor);
});

it('refuses an unbalanced group in the database itself', function () {
    $insert = fn (array $rows) => DB::transaction(function () use ($rows) {
        $group = (string) Str::ulid();
        foreach ($rows as [$type, $id, $direction, $amount]) {
            DB::table('ledger_entries')->insert([
                'group_id' => $group, 'entry_type' => 'teste', 'account_type' => $type, 'account_id' => $id,
                'direction' => $direction, 'amount_minor' => $amount, 'currency' => 'MZN', 'created_at' => now(),
            ]);
        }
        // Os testes correm dentro de uma transacção; em produção o COMMIT dispara esta verificação.
        DB::statement('SET CONSTRAINTS ledger_group_balanced IMMEDIATE');
        DB::statement('SET CONSTRAINTS ledger_group_balanced DEFERRED');
    });

    expect(fn () => $insert([['yafika', null, 'debit', 100], ['provider', null, 'credit', 99]]))->toThrow(QueryException::class);

    // Equilibrado passa.
    $insert([['yafika', null, 'debit', 100], ['provider', null, 'credit', 100]]);
    expect(LedgerEntry::query()->count())->toBe(2);
});

it('refuses invalid entries: zero amount, bad direction, account owner rules', function () {
    $row = fn (array $o) => array_merge([
        'group_id' => (string) Str::ulid(), 'entry_type' => 't', 'account_type' => 'yafika', 'account_id' => null,
        'direction' => 'credit', 'amount_minor' => 100, 'currency' => 'MZN', 'created_at' => now(),
    ], $o);

    foreach ([['amount_minor' => 0], ['direction' => 'sideways'], ['account_type' => 'banco'], ['account_type' => 'store', 'account_id' => null], ['account_type' => 'yafika', 'account_id' => 5]] as $bad) {
        expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert($row($bad))))->toThrow(QueryException::class);
    }
});
