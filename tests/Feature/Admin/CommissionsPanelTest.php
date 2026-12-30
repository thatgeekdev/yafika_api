<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Pages\CommissionsReceivable;
use App\Filament\Parceiro\Pages\MyCommissions;
use App\Models\CommissionPayment;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->store = Store::factory()->create(['name' => 'Maputo Food']);
    $this->other = Store::factory()->create(['name' => 'Padaria Central']);

    foreach ([[$this->store, 2], [$this->other, 1]] as [$store, $count]) {
        for ($i = 0; $i < $count; $i++) {
            Order::factory()->create([
                'store_id' => $store->id,
                'status' => OrderStatus::Completed->value,
                'payment_method' => PaymentMethod::Direct->value,
                'items_subtotal_minor' => 70000, 'delivery_fee_minor' => 15782, 'total_minor' => 85782, 'courier_amount_minor' => 12626,
                'commission_bps' => 1000, 'commission_minor' => 7000, 'store_amount_minor' => 63000,
                'completed_at' => now(),
            ]);
        }
    }
});

function asAdmin(object $test, RoleName $role = RoleName::Admin)
{
    Filament::setCurrentPanel('admin');
    $test->actingAs(User::factory()->create()->assignRole($role->value));
}

it('lista as lojas com o que devem, mais devedoras primeiro', function () {
    asAdmin($this);

    Livewire::test(CommissionsReceivable::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords(Store::query()->whereIn('id', [$this->store->id, $this->other->id])->get()->sortByDesc(fn ($s) => $s->id === $this->store->id), inOrder: false)
        ->assertSee('140,00 MT')
        ->assertSee('210,00 MT');
});

it('só o administrador abre a página, o operador não', function () {
    asAdmin($this, RoleName::Operador);
    expect(CommissionsReceivable::canAccess())->toBeFalse();

    asAdmin($this);
    expect(CommissionsReceivable::canAccess())->toBeTrue();
});

it('regista um recebimento pelo painel', function () {
    asAdmin($this);
    $row = app(App\Services\Commissions\CommissionReceivableService::class)->storesQuery()->whereKey($this->store->id)->sole();

    Livewire::test(CommissionsReceivable::class)
        ->callTableAction('register', $row, [
            'amount' => '50,00', 'paid_at' => now()->toDateString(), 'method' => 'mpesa', 'reference' => 'MPX1',
        ])
        ->assertNotified('Recebimento registado.');

    $payment = CommissionPayment::query()->sole();
    expect($payment->amount_minor)->toBe(5000)->and($payment->store_id)->toBe($this->store->id)->and($payment->reference)->toBe('MPX1');
});

it('avisa quando o valor passa do saldo e não grava nada', function () {
    asAdmin($this);
    $row = app(App\Services\Commissions\CommissionReceivableService::class)->storesQuery()->whereKey($this->store->id)->sole();

    Livewire::test(CommissionsReceivable::class)
        ->callTableAction('register', $row, ['amount' => '999,00', 'paid_at' => now()->toDateString(), 'method' => 'cash'])
        ->assertNotified();

    expect(CommissionPayment::query()->count())->toBe(0);
});

it('exporta o relatório em CSV', function () {
    asAdmin($this);

    $response = Livewire::test(CommissionsReceivable::class)->callAction('export');

    $response->assertFileDownloaded();

    $csv = base64_decode((string) data_get($response->effects, 'download.content'));

    expect($csv)->toContain('Loja;Pedidos')
        ->toContain('"Maputo Food";2;1400,00;140,00;0,00;140,00')
        ->toContain('"Padaria Central";1;700,00;70,00;0,00;70,00');
});

it('estorna um recebimento pelo painel e o histórico mostra o estorno', function () {
    asAdmin($this);
    $service = app(App\Services\Commissions\CommissionReceivableService::class);
    $payment = $service->register(auth()->user(), $this->store, 3000, now(), 'cash', 'NUM1');
    $row = $service->storesQuery()->whereKey($this->store->id)->sole();

    Livewire::test(CommissionsReceivable::class)
        ->callTableAction('reverse', $row, ['payment_id' => $payment->id, 'reason' => 'Valor registado por engano'])
        ->assertNotified('Recebimento estornado.');

    expect(CommissionPayment::query()->where('kind', 'reversal')->sole()->reverses_id)->toBe($payment->id)
        ->and($service->balanceFor($this->store))->toBe(14000);

    $html = view('filament.pages.commission-detail', [
        'store' => $this->store,
        'orders' => $service->dueOrders()->where('orders.store_id', $this->store->id)->get(),
        'payments' => CommissionPayment::query()->where('store_id', $this->store->id)->orderByDesc('id')->get(),
    ])->render();

    expect($html)->toContain('NUM1')->toContain('estorno')->toContain('30,00 MT');
});

describe('painel do parceiro', function () {
    function asStoreMember(object $test, StoreMemberRole $role): User
    {
        $user = User::factory()->create();
        StoreMember::factory()->create(['store_id' => $test->store->id, 'user_id' => $user->id, 'role' => $role->value]);
        Filament::setCurrentPanel('parceiro');
        $test->actingAs($user);
        Filament::setTenant($test->store);

        return $user;
    }

    it('o dono vê o que deve e o que já pagou', function () {
        $admin = User::factory()->create()->assignRole(RoleName::Admin->value);
        app(App\Services\Commissions\CommissionReceivableService::class)->register($admin, $this->store, 4000, now(), 'mpesa', 'REF77');
        asStoreMember($this, StoreMemberRole::Owner);

        Livewire::test(MyCommissions::class)
            ->assertSuccessful()
            ->assertSee('140,00 MT')
            ->assertSee('40,00 MT')
            ->assertSee('100,00 MT')
            ->assertSee('REF77');
    });

    it('o funcionário da loja não vê as comissões', function () {
        asStoreMember($this, StoreMemberRole::Staff);

        expect(MyCommissions::canAccess())->toBeFalse();
    });

    it('não mostra dados de outra loja', function () {
        $admin = User::factory()->create()->assignRole(RoleName::Admin->value);
        app(App\Services\Commissions\CommissionReceivableService::class)->register($admin, $this->other, 3000, now(), 'mpesa', 'OUTRA99');
        asStoreMember($this, StoreMemberRole::Owner);

        Livewire::test(MyCommissions::class)->assertDontSee('OUTRA99');
    });
});
