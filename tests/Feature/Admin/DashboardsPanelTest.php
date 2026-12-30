<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Pages\AdminDashboard;
use App\Filament\Parceiro\Pages\PartnerOverview;
use App\Filament\Parceiro\Pages\StoreDashboard;
use App\Filament\Support\DashboardScope;
use App\Filament\Widgets\MetricChart;
use App\Filament\Widgets\MetricStats;
use App\Filament\Widgets\RankingTable;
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
                'placed_at' => now(), 'completed_at' => now(),
            ]);
        }
    }
});

function dashAdmin(object $test, RoleName $role = RoleName::Admin): User
{
    Filament::setCurrentPanel('admin');
    $user = User::factory()->create()->assignRole($role->value);
    $test->actingAs($user);

    return $user;
}

function dashMember(object $test, Store $store, StoreMemberRole $role): User
{
    $user = User::factory()->create();
    StoreMember::query()->create(['store_id' => $store->id, 'user_id' => $user->id, 'role' => $role->value]);
    Filament::setCurrentPanel('parceiro');
    $test->actingAs($user);
    Filament::setTenant($store);

    return $user;
}

it('o painel do administrador abre e mostra receita e comissões', function () {
    dashAdmin($this);

    Livewire::test(AdminDashboard::class)->assertSuccessful();

    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'kpis', 'pageFilters' => ['preset' => 'today']])
        ->assertSee('Receita da Yafika')
        ->assertSee('Pedidos');

    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'money'])->assertSee('Comissões a receber das lojas');
    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'now'])->assertSee('Entregas por atribuir');
});

it('o operador vê o painel mas não a receita nem as comissões', function () {
    dashAdmin($this, RoleName::Operador);

    expect(AdminDashboard::canAccess())->toBeTrue()
        ->and(DashboardScope::canSeeMoney('admin'))->toBeFalse();

    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'kpis'])
        ->assertDontSee('Receita da Yafika')
        ->assertDontSee('Comissão');

    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'money'])->assertDontSee('Comissões a receber');
    Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'now'])->assertDontSee('Numerário com entregadores');
});

it('quem não tem permissões de operação não abre o painel do administrador', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());

    expect(AdminDashboard::canAccess())->toBeFalse()
        ->and(DashboardScope::storeIds('admin'))->toBe([]);
});

it('os gráficos do administrador devolvem dados de todas as lojas', function () {
    dashAdmin($this);

    foreach (['orders', 'sales', 'hours', 'status', 'payment', 'customers', 'stores', 'neighborhoods', 'tickets'] as $metric) {
        Livewire::test(MetricChart::class, ['scope' => 'admin', 'metric' => $metric, 'pageFilters' => ['preset' => '30d']])->assertSuccessful();
    }

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'stores'])
        ->assertSee('Maputo Food')
        ->assertSee('Padaria Central');
    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'couriers'])->assertSuccessful();
});

it('o dono vê o dashboard da loja só com os dados dessa loja', function () {
    dashMember($this, $this->store, StoreMemberRole::Owner);

    expect(StoreDashboard::canAccess())->toBeTrue()
        ->and(DashboardScope::storeIds('store'))->toBe([$this->store->id]);

    Livewire::test(StoreDashboard::class)->assertSuccessful();
    Livewire::test(MetricStats::class, ['scope' => 'store', 'group' => 'queue'])->assertSee('Pedidos à espera da sua resposta');
    Livewire::test(MetricStats::class, ['scope' => 'store', 'group' => 'kpis', 'pageFilters' => ['preset' => 'today']])->assertSee('Comissão da Yafika');
    Livewire::test(MetricStats::class, ['scope' => 'store', 'group' => 'money'])->assertSee('Comissão por pagar à Yafika');
});

it('o funcionário da loja não vê comissões nem dinheiro da Yafika', function () {
    dashMember($this, $this->store, StoreMemberRole::Staff);

    expect(StoreDashboard::canAccess())->toBeTrue()
        ->and(DashboardScope::canSeeMoney('store'))->toBeFalse();

    Livewire::test(MetricStats::class, ['scope' => 'store', 'group' => 'kpis'])->assertDontSee('Comissão da Yafika');
    Livewire::test(MetricStats::class, ['scope' => 'store', 'group' => 'money'])->assertDontSee('Comissão por pagar');
});

it('um utilizador de outra loja não vê dados desta', function () {
    dashMember($this, $this->other, StoreMemberRole::Owner);
    Filament::setTenant($this->store);

    expect(StoreDashboard::canAccess())->toBeFalse()
        ->and(DashboardScope::storeIds('store'))->toBe([]);
});

it('a visão do parceiro junta as lojas do dono e deixa escolher uma', function () {
    $owner = dashMember($this, $this->store, StoreMemberRole::Owner);
    $second = Store::factory()->create(['name' => 'Segunda Loja']);
    StoreMember::query()->create(['store_id' => $second->id, 'user_id' => $owner->id, 'role' => StoreMemberRole::Owner->value]);

    expect(PartnerOverview::canAccess())->toBeTrue()
        ->and(DashboardScope::storeIds('partner', null))->toEqualCanonicalizing([$this->store->id, $second->id])
        ->and(DashboardScope::storeIds('partner', ['store' => (string) $second->id]))->toBe([$second->id])
        ->and(DashboardScope::storeIds('partner', ['store' => (string) $this->other->id]))->toEqualCanonicalizing([$this->store->id, $second->id])
        ->and(DashboardScope::storeIds('partner', ['store' => 'all']))->toEqualCanonicalizing([$this->store->id, $second->id]);

    Livewire::test(PartnerOverview::class)->assertSuccessful();
    Livewire::test(RankingTable::class, ['scope' => 'partner', 'ranking' => 'comparison'])
        ->assertSee('Maputo Food')
        ->assertDontSee('Padaria Central');
});

it('só os donos abrem a visão do parceiro', function () {
    dashMember($this, $this->store, StoreMemberRole::Staff);

    expect(PartnerOverview::canAccess())->toBeFalse();
});

it('exporta o dashboard em CSV com BOM e ponto e vírgula', function () {
    dashAdmin($this);

    $response = Livewire::test(AdminDashboard::class)
        ->set('filters.preset', 'today')
        ->callAction('export');

    $csv = base64_decode((string) data_get($response->effects, 'download.content'));

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Indicador;Período;"Período anterior";Variação')
        ->and($csv)->toContain('Receita da Yafika')
        ->and($csv)->toContain('Maputo Food');
});

it('a exportação do operador não leva dinheiro da Yafika', function () {
    dashAdmin($this, RoleName::Operador);

    $response = Livewire::test(AdminDashboard::class)->callAction('export');
    $csv = base64_decode((string) data_get($response->effects, 'download.content'));

    expect($csv)->not->toContain('Receita da Yafika')->and($csv)->not->toContain('Comissão da Yafika');
});

it('as páginas inteiras abrem por HTTP em cada painel', function () {
    dashAdmin($this);
    $this->get('/admin')->assertOk()->assertSee('Exportar (CSV)');

    dashMember($this, $this->store, StoreMemberRole::Owner);
    $this->get('/parceiro/'.$this->store->slug)->assertOk()->assertSee('Exportar (CSV)');
    $this->get('/parceiro/'.$this->store->slug.'/visao-geral')->assertOk()->assertSee('Todas as minhas lojas');
});

it('a tabela de dinheiro separa produtos (lojas), entregas, comissão e parte da Yafika', function () {
    dashAdmin($this);

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'money'])
        ->assertSuccessful()
        ->assertSee('Directo (loja + entregador)')
        ->assertSee('Produtos (para as lojas)')
        ->assertSee('Entregas (para os entregadores)')
        ->assertSee('2 100,00 MT')   // 3 pedidos × 700,00 de produtos
        ->assertSee('473,46 MT')     // 3 × 157,82 de entregas
        ->assertSee('210,00 MT')     // 3 × 70,00 de comissão
        ->assertSee('94,68 MT')      // 3 × (157,82 − 126,26) parte da Yafika na entrega
        ->assertSee('2 573,46 MT');  // total cobrado
});

it('o operador vê o dinheiro dos pedidos mas não a comissão nem a parte da Yafika', function () {
    dashAdmin($this, RoleName::Operador);

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'money'])
        ->assertSee('2 573,46 MT')
        ->assertDontSee('Comissão da Yafika')
        ->assertDontSee('Parte da Yafika');
});

it('a loja vê só os produtos; o dono vê ainda comissão e o que fica consigo', function () {
    dashMember($this, $this->store, StoreMemberRole::Staff);
    Livewire::test(RankingTable::class, ['scope' => 'store', 'ranking' => 'money'])
        ->assertSee('1 400,00 MT')
        ->assertDontSee('Comissão da Yafika')
        ->assertDontSee('entregadores');

    dashMember($this, $this->store, StoreMemberRole::Owner);
    Livewire::test(RankingTable::class, ['scope' => 'store', 'ranking' => 'money'])
        ->assertSee('Comissão da Yafika')
        ->assertSee('140,00 MT')
        ->assertSee('1 260,00 MT');
});

it('as tabelas de indicadores e de movimento por dia mostram números reais', function () {
    dashAdmin($this);

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'indicators'])
        ->assertSee('Indicador')
        ->assertSee('Variação')
        ->assertSee('Vendas de produtos')
        ->assertSee('2 100,00 MT')
        ->assertSee('Receita da Yafika');

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'daily'])
        ->assertSee('Movimento por dia')
        ->assertSee(now('Africa/Maputo')->format('d/m/Y'))
        ->assertSee('2 100,00 MT');
});

it('as páginas dos dashboards incluem as novas tabelas', function () {
    dashAdmin($this);
    $names = collect((new AdminDashboard)->getWidgets())->map(fn ($w) => $w->getProperties()['ranking'] ?? null)->filter()->all();
    expect($names)->toContain('indicators', 'money', 'daily', 'stores', 'couriers');
});

it('os cartões e as tabelas dos dashboards levam ícone', function () {
    dashAdmin($this);

    $stats = Livewire::test(MetricStats::class, ['scope' => 'admin', 'group' => 'now'])->html();
    expect($stats)->toContain('<svg');

    Livewire::test(RankingTable::class, ['scope' => 'admin', 'ranking' => 'money'])->assertSeeHtml('<svg');
});
