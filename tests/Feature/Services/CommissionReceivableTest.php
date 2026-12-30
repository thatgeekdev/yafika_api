<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\CommissionPayment;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Commissions\CommissionReceivableService;
use App\Services\Ledger\LedgerPostingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    $this->service = app(CommissionReceivableService::class);
    $this->store = Store::factory()->create();
});

/** Pedido concluído com subtotal 70 000 e comissão de 10 % (7 000), por omissão directo. */
function commissionOrder(Store $store, array $attributes = []): Order
{
    return Order::factory()->create(array_merge([
        'store_id' => $store->id,
        'status' => OrderStatus::Completed->value,
        'payment_method' => PaymentMethod::Direct->value,
        'items_subtotal_minor' => 70000,
        'delivery_fee_minor' => 15782,
        'total_minor' => 85782,
        'courier_amount_minor' => 12626,
        'commission_bps' => 1000,
        'commission_minor' => 7000,
        'store_amount_minor' => 63000,
        'completed_at' => now(),
    ], $attributes));
}

function rowFor(Store $store, ?string $from = null, ?string $until = null): object
{
    return app(CommissionReceivableService::class)->storesQuery($from, $until)->whereKey($store->id)->sole();
}

it('só os pedidos directos concluídos geram comissão', function () {
    commissionOrder($this->store);
    commissionOrder($this->store);
    commissionOrder($this->store, ['status' => OrderStatus::Cancelled->value]);
    commissionOrder($this->store, ['status' => OrderStatus::Rejected->value]);
    commissionOrder($this->store, ['payment_method' => PaymentMethod::Cash->value]);
    commissionOrder($this->store, ['commission_bps' => null, 'commission_minor' => null, 'store_amount_minor' => null]);

    $row = rowFor($this->store);

    expect((int) $row->orders_count)->toBe(2)
        ->and((int) $row->sales_minor)->toBe(140000)
        ->and((int) $row->due_minor)->toBe(14000)
        ->and((int) $row->balance_minor)->toBe(14000)
        ->and($this->service->balanceFor($this->store))->toBe(14000);
});

it('um pedido anulado no razão deixa de gerar comissão', function () {
    $order = commissionOrder($this->store);
    app(LedgerPostingService::class)->postOrderCompleted($order, User::factory()->create()->id);
    expect($this->service->balanceFor($this->store))->toBe(7000);

    app(LedgerPostingService::class)->reverseOrder($order, 'reembolso combinado com a loja');

    expect($this->service->balanceFor($this->store))->toBe(0);
});

it('o período muda o devido e o recebido mas não o saldo de sempre', function () {
    commissionOrder($this->store, ['completed_at' => '2026-12-05 10:00:00']);
    commissionOrder($this->store, ['completed_at' => '2026-12-20 10:00:00']);

    $row = rowFor($this->store, '2026-12-15', '2026-12-31');

    expect((int) $row->due_minor)->toBe(7000)
        ->and((int) $row->orders_count)->toBe(1)
        ->and((int) $row->balance_minor)->toBe(14000);
});

it('as datas do período contam-se em Maputo, inclusivas', function () {
    // 22:30 UTC de 14 já é dia 15 em Maputo (UTC+2).
    commissionOrder($this->store, ['completed_at' => '2026-12-14 22:30:00']);

    expect((int) rowFor($this->store, '2026-12-15', '2026-12-15')->due_minor)->toBe(7000)
        ->and($this->service->storesQuery('2026-12-14', '2026-12-14')->whereKey($this->store->id)->sole()->due_minor)->toBe(0);
});

it('regista um recebimento e baixa o saldo', function () {
    commissionOrder($this->store);
    commissionOrder($this->store);

    $payment = $this->service->register($this->admin, $this->store, 5000, now()->subHour(), 'mpesa', 'MP123', 'Primeira parte');

    expect($payment->kind)->toBe('payment')
        ->and($payment->registered_by)->toBe($this->admin->id)
        ->and($this->service->balanceFor($this->store))->toBe(9000)
        ->and((int) rowFor($this->store)->received_minor)->toBe(5000)
        ->and(AuditLog::query()->where('action', 'commission_payment.registered')->count())->toBe(1);
});

it('não aceita mais do que o saldo em aberto', function () {
    commissionOrder($this->store);

    expect(fn () => $this->service->register($this->admin, $this->store, 7001, now(), 'cash'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'exceeds_balance');

    expect(CommissionPayment::query()->count())->toBe(0);
});

it('não aceita valor zero, método inválido nem data futura', function () {
    commissionOrder($this->store);

    expect(fn () => $this->service->register($this->admin, $this->store, 0, now(), 'mpesa'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'invalid_amount');
    expect(fn () => $this->service->register($this->admin, $this->store, 100, now(), 'cheque'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'invalid_method');
    expect(fn () => $this->service->register($this->admin, $this->store, 100, now()->addDay(), 'mpesa'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'invalid_date');
});

it('a mesma referência não entra duas vezes na mesma loja', function () {
    commissionOrder($this->store);
    $this->service->register($this->admin, $this->store, 1000, now(), 'mpesa', 'MP1');

    expect(fn () => $this->service->register($this->admin, $this->store, 1000, now(), 'mpesa', 'MP1'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'reference_already_used');

    // Outra loja pode ter a mesma referência.
    $other = Store::factory()->create();
    commissionOrder($other);
    expect($this->service->register($this->admin, $other, 1000, now(), 'mpesa', 'MP1'))->toBeInstanceOf(CommissionPayment::class);
});

it('só quem tem permissão de liquidações regista recebimentos', function () {
    commissionOrder($this->store);
    $operator = User::factory()->create()->assignRole(RoleName::Operador->value);

    expect(fn () => $this->service->register($operator, $this->store, 1000, now(), 'mpesa'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'forbidden' && $e->status === 403);
});

it('estorna um recebimento com um lançamento novo e devolve o saldo', function () {
    commissionOrder($this->store);
    $payment = $this->service->register($this->admin, $this->store, 7000, now(), 'transfer', 'TR9');
    expect($this->service->balanceFor($this->store))->toBe(0);

    $reversal = $this->service->reverse($this->admin, $payment, 'Registado na loja errada');

    expect($reversal->kind)->toBe('reversal')
        ->and($reversal->reverses_id)->toBe($payment->id)
        ->and($reversal->amount_minor)->toBe(7000)
        ->and($this->service->balanceFor($this->store))->toBe(7000)
        ->and(CommissionPayment::query()->count())->toBe(2);

    expect(fn () => $this->service->reverse($this->admin, $payment, 'outra vez'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'already_reversed');
    expect(fn () => $this->service->reverse($this->admin, $reversal, 'estornar o estorno'))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'not_reversible');
});

it('o estorno exige um motivo', function () {
    commissionOrder($this->store);
    $payment = $this->service->register($this->admin, $this->store, 1000, now(), 'cash');

    expect(fn () => $this->service->reverse($this->admin, $payment, ' '))
        ->toThrow(fn (ApiException $e) => $e->errorCode === 'reason_required');
});

it('a base de dados não deixa editar nem apagar recebimentos', function () {
    commissionOrder($this->store);
    $payment = $this->service->register($this->admin, $this->store, 1000, now(), 'cash');

    expect(fn () => DB::table('commission_payments')->where('id', $payment->id)->update(['amount_minor' => 1]))->toThrow(QueryException::class);
    expect(fn () => DB::table('commission_payments')->where('id', $payment->id)->delete())->toThrow(QueryException::class);
});

it('os totais somam as lojas', function () {
    $other = Store::factory()->create();
    commissionOrder($this->store);
    commissionOrder($other);
    commissionOrder($other);
    $this->service->register($this->admin, $other, 4000, now(), 'mpesa', 'X1');

    expect($this->service->totals())->toBe([
        'due_minor' => 21000,
        'received_minor' => 4000,
        'balance_minor' => 17000,
        'stores_owing' => 2,
    ]);
});
