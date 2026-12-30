<?php

use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Filament\Parceiro\Pages\EditStoreProfile;
use App\Filament\Parceiro\Resources\StoreHours\Pages\ManageStoreHours;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->store = Store::factory()->create(['name' => 'Maputo Food', 'phone' => '+258841111111', 'address_line' => 'Av. 25 de Setembro', 'description' => 'Antes']);
    $this->owner = User::factory()->create();
    StoreMember::query()->create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'role' => StoreMemberRole::Owner->value]);
});

function asPartnerOwner(object $test): void
{
    Filament::setCurrentPanel('parceiro');
    $test->actingAs($test->owner);
    Filament::setTenant($test->store);
}

it('o horário da loja grava, edita e apaga, e o que se vê é o que ficou gravado', function () {
    asPartnerOwner($this);

    Livewire::test(ManageStoreHours::class)
        ->callAction('create', ['day_of_week' => 2, 'opens_at' => '08:00', 'closes_at' => '20:30'])
        ->assertHasNoFormErrors();

    $hour = StoreHour::query()->where('store_id', $this->store->id)->sole();
    expect($hour->day_of_week)->toBe(2)
        ->and(substr((string) $hour->opens_at, 0, 5))->toBe('08:00')
        ->and(substr((string) $hour->closes_at, 0, 5))->toBe('20:30');

    Livewire::test(ManageStoreHours::class)
        ->assertCanSeeTableRecords([$hour])->assertSee('08:00')->assertSee('20:30')
        ->callAction(TestAction::make('edit')->table($hour), ['day_of_week' => 2, 'opens_at' => '09:15', 'closes_at' => '22:00'])
        ->assertHasNoFormErrors();

    expect(substr((string) $hour->fresh()->opens_at, 0, 5))->toBe('09:15')
        ->and(substr((string) $hour->fresh()->closes_at, 0, 5))->toBe('22:00');

    Livewire::test(ManageStoreHours::class)->callAction(TestAction::make('delete')->table($hour));
    expect(StoreHour::query()->where('store_id', $this->store->id)->count())->toBe(0);
});

it('o perfil da loja grava telefone, morada, descrição e pausa, e regista na auditoria', function () {
    asPartnerOwner($this);

    Livewire::test(EditStoreProfile::class)
        ->fillForm(['phone' => '84 222 3333', 'address_line' => 'Rua Nova 10', 'description' => 'Depois', 'is_paused' => true, 'mpesa_number' => null, 'mpesa_holder' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    $store = $this->store->fresh();
    expect($store->phone)->toBe('+258842223333')
        ->and($store->address_line)->toBe('Rua Nova 10')
        ->and($store->description)->toBe('Depois')
        ->and($store->is_paused)->toBeTrue()
        ->and($store->name)->toBe('Maputo Food');

    expect(AuditLog::query()->where('action', 'store.updated')->count())->toBe(1);

    Livewire::test(EditStoreProfile::class)->assertFormSet(['phone' => '+258842223333', 'address_line' => 'Rua Nova 10', 'description' => 'Depois', 'is_paused' => true]);
});

it('um telefone inválido no perfil da loja é recusado com mensagem, sem erro técnico', function () {
    asPartnerOwner($this);

    Livewire::test(EditStoreProfile::class)
        ->fillForm(['phone' => '12', 'address_line' => 'Rua Nova 10'])
        ->call('save')
        ->assertHasFormErrors(['phone']);

    expect($this->store->fresh()->phone)->toBe('+258841111111');
});

it('o administrador edita nome e email de um utilizador e o valor fica gravado', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin->value));
    $user = User::factory()->create(['name' => 'Nome Antigo', 'email' => 'antigo@yafika.test']);

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['name' => 'Nome Novo', 'email' => 'novo@yafika.test'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->name)->toBe('Nome Novo')->and($user->fresh()->email)->toBe('novo@yafika.test');

    // email duplicado é recusado e nada muda
    $other = User::factory()->create(['email' => 'ocupado@yafika.test']);
    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['name' => 'Outro', 'email' => $other->email])
        ->call('save')
        ->assertHasFormErrors(['email']);
    expect($user->fresh()->name)->toBe('Nome Novo');
});
