<?php

use App\Enums\PartnerStatus;
use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Resources\Partners\Pages\CreatePartner;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Stores\Pages\CreateStore;
use App\Filament\Resources\Stores\Pages\EditStore;
use App\Filament\Resources\Stores\RelationManagers\MembersRelationManager;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\City;
use App\Models\Partner;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\Admin\StoreMemberService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
    $this->city = City::factory()->active()->create();
});

function storeForm(array $override = []): array
{
    return array_merge([
        'name' => 'Padaria Central',
        'phone' => '84 123 4567',
        'description' => 'Pão fresco.',
        'address_line' => 'Av. Eduardo Mondlane, Beira',
        'latitude' => '-19,8436',
        'longitude' => '34,8389',
        'max_radius_km' => '6,5',
        'is_published' => true,
        'is_paused' => false,
    ], $override);
}

describe('permissões', function () {
    it('só o admin gere parceiros e lojas', function () {
        $operator = User::factory()->create()->assignRole(RoleName::Operador->value);

        $this->actingAs($operator)->get('/admin/partners')->assertForbidden();
        $this->actingAs($operator)->get('/admin/stores')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/partners')->assertOk();
        $this->actingAs($this->admin)->get('/admin/stores')->assertOk();
    });
});

describe('parceiros', function () {
    it('cria um parceiro, com a comissão em branco até haver acordo', function () {
        Livewire::actingAs($this->admin)->test(CreatePartner::class)
            ->fillForm(['name' => 'Padaria Lda', 'nuit' => '123456789', 'status' => 'active', 'commission' => null])
            ->call('create')
            ->assertHasNoFormErrors();

        $partner = Partner::query()->firstOrFail();

        expect($partner->commission_bps)->toBeNull()
            ->and($partner->status)->toBe(PartnerStatus::Active)
            ->and(AuditLog::query()->where('action', 'partner.created')->exists())->toBeTrue();
    });

    it('guarda a comissão em pontos-base', function () {
        $partner = Partner::factory()->create(['commission_bps' => null]);

        Livewire::actingAs($this->admin)->test(EditPartner::class, ['record' => $partner->getKey()])
            ->fillForm(['commission' => '12,5'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($partner->fresh()->commission_bps)->toBe(1250);
    });

    it('recusa NUIT e comissão inválidos', function (array $override, string $field) {
        Livewire::actingAs($this->admin)->test(CreatePartner::class)
            ->fillForm(array_merge(['name' => 'X Lda', 'status' => 'active'], $override))
            ->call('create')
            ->assertHasFormErrors([$field]);
    })->with([
        'nuit curto' => [['nuit' => '1234'], 'nuit'],
        'nuit com letras' => [['nuit' => '12345678a'], 'nuit'],
        'comissão acima de 100' => [['commission' => '101'], 'commission'],
        'comissão com texto' => [['commission' => 'dez'], 'commission'],
    ]);
});

describe('lojas', function () {
    it('cria uma loja com slug único, categorias, raio em metros e abre-a para juntar o dono', function () {
        $partner = Partner::factory()->create();
        $category = Category::factory()->create();

        Livewire::actingAs($this->admin)->test(CreateStore::class)
            ->fillForm(storeForm(['partner_id' => $partner->id, 'city_id' => $this->city->id, 'categories' => [$category->id]]))
            ->call('create')
            ->assertHasNoFormErrors();

        $store = Store::query()->firstOrFail();

        expect($store->slug)->toBe('padaria-central')
            ->and($store->phone)->toBe('+258841234567')
            ->and($store->max_delivery_radius_m)->toBe(6500)
            ->and((float) $store->latitude)->toBe(-19.8436)
            ->and($store->is_published)->toBeTrue()
            ->and($store->categories()->pluck('categories.id')->all())->toBe([$category->id])
            ->and(AuditLog::query()->where('action', 'store.created')->exists())->toBeTrue();
    });

    it('duas lojas com o mesmo nome não repetem o endereço', function () {
        $partner = Partner::factory()->create();

        foreach ([1, 2] as $ignored) {
            Livewire::actingAs($this->admin)->test(CreateStore::class)
                ->fillForm(storeForm(['partner_id' => $partner->id, 'city_id' => $this->city->id]))
                ->call('create')
                ->assertHasNoFormErrors();
        }

        expect(Store::query()->orderBy('id')->pluck('slug')->all())->toBe(['padaria-central', 'padaria-central-2']);
    });

    it('recusa publicar sem localização e coordenadas trocadas ou incompletas', function (array $override, string $field) {
        $partner = Partner::factory()->create();

        Livewire::actingAs($this->admin)->test(CreateStore::class)
            ->fillForm(storeForm(array_merge(['partner_id' => $partner->id, 'city_id' => $this->city->id], $override)))
            ->call('create')
            ->assertHasFormErrors([$field]);

        expect(Store::query()->count())->toBe(0);
    })->with([
        'publicada sem coordenadas' => [['latitude' => null, 'longitude' => null], 'latitude'],
        'coordenadas trocadas' => [['latitude' => '34,84', 'longitude' => '-19,84'], 'latitude'],
        'só a latitude' => [['longitude' => null], 'latitude'],
        'texto nas coordenadas' => [['latitude' => 'abc'], 'latitude'],
        'raio demasiado grande' => [['max_radius_km' => '500'], 'max_radius_km'],
        'telefone inválido' => [['phone' => '123'], 'phone'],
    ]);

    it('aceita uma loja não publicada sem coordenadas', function () {
        $partner = Partner::factory()->create();

        Livewire::actingAs($this->admin)->test(CreateStore::class)
            ->fillForm(storeForm(['partner_id' => $partner->id, 'city_id' => $this->city->id, 'is_published' => false, 'latitude' => null, 'longitude' => null]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Store::query()->count())->toBe(1);
    });

    it('edita a loja e mostra o raio como foi escrito', function () {
        $store = Store::factory()->create(['max_delivery_radius_m' => 6500]);

        Livewire::actingAs($this->admin)->test(EditStore::class, ['record' => $store->getKey()])
            ->assertFormSet(['max_radius_km' => '6,5', 'name' => $store->name])
            ->fillForm(['is_paused' => true, 'max_radius_km' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($store->fresh()->is_paused)->toBeTrue()
            ->and($store->fresh()->max_delivery_radius_m)->toBeNull()
            ->and(AuditLog::query()->where('action', 'store.updated')->exists())->toBeTrue();
    });
});

describe('categorias da loja', function () {
    it('guarda, troca e retira categorias ao editar', function () {
        $store = Store::factory()->create();
        [$a, $b] = Category::factory()->count(2)->create();

        Livewire::actingAs($this->admin)->test(EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['categories' => [$a->id]])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($store->categories()->pluck('categories.id')->all())->toBe([$a->id]);

        Livewire::actingAs($this->admin)->test(EditStore::class, ['record' => $store->getKey()])
            ->assertFormSet(['categories' => [$a->id]])
            ->fillForm(['categories' => [$b->id, $a->id]])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($store->categories()->pluck('categories.id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all());

        Livewire::actingAs($this->admin)->test(EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['categories' => []])
            ->call('save');
        expect($store->categories()->count())->toBe(0);
    });
});

describe('quem gere a loja', function () {
    beforeEach(function () {
        $this->store = Store::factory()->create();
        $this->owner = User::factory()->withEmail()->create();
    });

    it('liga uma conta existente à loja e dá-lhe o papel de parceiro', function () {
        Livewire::actingAs($this->admin)
            ->test(MembersRelationManager::class, ['ownerRecord' => $this->store, 'pageClass' => EditStore::class])
            ->callAction(TestAction::make('add')->table(), ['phone' => $this->owner->phone, 'role' => 'owner'])
            ->assertNotified('Pessoa adicionada à loja.');

        expect($this->owner->fresh()->hasRole(RoleName::Parceiro->value))->toBeTrue()
            ->and($this->owner->fresh()->roleInStore($this->store))->toBe(StoreMemberRole::Owner)
            ->and($this->owner->fresh()->canAccessPanel(Filament::getPanel('parceiro')))->toBeTrue()
            ->and(AuditLog::query()->where('action', 'store_member.added')->exists())->toBeTrue();
    });

    it('recusa quem não tem conta, não tem e-mail ou já faz parte', function () {
        $service = app(StoreMemberService::class);
        $noEmail = User::factory()->create(['email' => null]);

        expect(fn () => $service->add($this->store, '849999999', StoreMemberRole::Owner, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'Não existe nenhuma conta')
            ->and(fn () => $service->add($this->store, $noEmail->phone, StoreMemberRole::Owner, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'não tem e-mail')
            ->and(fn () => $service->add($this->store, 'abc', StoreMemberRole::Owner, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'telefone');

        $service->add($this->store, $this->owner->phone, StoreMemberRole::Owner, $this->admin);

        expect(fn () => $service->add($this->store, $this->owner->phone, StoreMemberRole::Staff, $this->admin))
            ->toThrow(InvalidArgumentException::class, 'já faz parte');
    });

    it('nunca deixa a loja sem dono', function () {
        $service = app(StoreMemberService::class);
        $member = $service->add($this->store, $this->owner->phone, StoreMemberRole::Owner, $this->admin);

        expect(fn () => $service->remove($member, $this->admin))->toThrow(InvalidArgumentException::class, 'pelo menos um dono')
            ->and(fn () => $service->changeRole($member, StoreMemberRole::Staff, $this->admin))->toThrow(InvalidArgumentException::class, 'pelo menos um dono');

        $second = User::factory()->withEmail()->create();
        $service->add($this->store, $second->phone, StoreMemberRole::Owner, $this->admin);
        $service->changeRole($member->fresh(), StoreMemberRole::Staff, $this->admin);

        expect($member->fresh()->role)->toBe(StoreMemberRole::Staff);
    });

    it('ao remover a última loja a conta deixa de ser de parceiro', function () {
        $service = app(StoreMemberService::class);
        $service->add($this->store, $this->owner->phone, StoreMemberRole::Staff, $this->admin);
        $member = StoreMember::query()->where('user_id', $this->owner->id)->firstOrFail();

        $service->remove($member, $this->admin);

        expect($this->owner->fresh()->hasRole(RoleName::Parceiro->value))->toBeFalse()
            ->and(StoreMember::query()->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'store_member.removed')->exists())->toBeTrue();
    });

    it('a loja criada e publicada aparece aos clientes', function () {
        $partner = Partner::factory()->create();

        Livewire::actingAs($this->admin)->test(CreateStore::class)
            ->fillForm(storeForm(['partner_id' => $partner->id, 'city_id' => $this->city->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->getJson('/api/v1/stores')->assertOk()->assertJsonFragment(['name' => 'Padaria Central']);
    });
});
