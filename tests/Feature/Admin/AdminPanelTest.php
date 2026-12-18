<?php

use App\Enums\CourierStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Filament\Resources\CourierProfiles\Pages\ViewCourierProfile;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AuditLog;
use App\Models\CourierProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
});

function staffUser(RoleName $role, array $attributes = []): User
{
    return User::factory()->create($attributes)->assignRole($role->value);
}

describe('acesso ao painel /admin', function () {
    it('deixa entrar operador e admin', function (RoleName $role) {
        $user = staffUser($role);

        expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();

        $this->actingAs($user)->get('/admin')->assertOk();
    })->with([RoleName::Operador, RoleName::Admin]);

    it('não deixa entrar um cliente, um entregador nem um parceiro', function (RoleName $role) {
        $user = User::factory()->create()->assignRole($role->value);

        expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

        $this->actingAs($user)->get('/admin')->assertForbidden();
    })->with([RoleName::Cliente, RoleName::Entregador, RoleName::Parceiro]);

    it('não deixa entrar uma conta suspensa da equipa', function () {
        $user = staffUser(RoleName::Admin, ['status' => UserStatus::Suspended->value]);

        expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
    });

    it('pede login a quem não tem sessão', function () {
        $this->get('/admin')->assertRedirect('/admin/login');
    });
});

describe('utilizadores', function () {
    it('o admin suspende e reactiva uma conta, com auditoria', function () {
        $admin = staffUser(RoleName::Admin);
        $target = User::factory()->create();

        Livewire::actingAs($admin)->test(ViewUser::class, ['record' => $target->getKey()])
            ->callAction('suspend', ['reason' => 'Fraude.'])
            ->assertNotified();

        expect($target->fresh()->status)->toBe(UserStatus::Suspended)
            ->and(AuditLog::query()->where('action', 'user.suspended')->exists())->toBeTrue();

        Livewire::actingAs($admin)->test(ViewUser::class, ['record' => $target->getKey()])
            ->callAction('reactivate');

        expect($target->fresh()->status)->toBe(UserStatus::Active);
    });

    it('o operador não vê o botão de suspender', function () {
        $operator = staffUser(RoleName::Operador);
        $target = User::factory()->create();

        Livewire::actingAs($operator)->test(ViewUser::class, ['record' => $target->getKey()])
            ->assertActionHidden('suspend');
    });
});

describe('entregadores', function () {
    it('o operador aprova uma candidatura pendente', function () {
        $operator = staffUser(RoleName::Operador);
        $profile = CourierProfile::factory()->create();

        Livewire::actingAs($operator)->test(ViewCourierProfile::class, ['record' => $profile->getKey()])
            ->callAction('approve')
            ->assertNotified();

        expect($profile->fresh()->status)->toBe(CourierStatus::Approved)
            ->and($profile->user->fresh()->hasRole(RoleName::Entregador->value))->toBeTrue();
    });

    it('rejeitar exige um motivo', function () {
        $operator = staffUser(RoleName::Operador);
        $profile = CourierProfile::factory()->create();

        Livewire::actingAs($operator)->test(ViewCourierProfile::class, ['record' => $profile->getKey()])
            ->callAction('reject', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        expect($profile->fresh()->status)->toBe(CourierStatus::Pending);
    });
});
