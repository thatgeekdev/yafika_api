<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('creates the five roles and the base permissions', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'cliente', 'entregador', 'operador', 'parceiro'])
        ->and(Permission::query()->count())->toBe(count(PermissionName::cases()));
});

it('can run more than once without duplicating anything', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->count())->toBe(5)
        ->and(Permission::query()->count())->toBe(count(PermissionName::cases()));
});

it('gives the admin every permission, the operator only some and the others none', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $admin = Role::findByName(RoleName::Admin->value);
    $operator = Role::findByName(RoleName::Operador->value);

    expect($admin->permissions)->toHaveCount(count(PermissionName::cases()))
        ->and($operator->hasPermissionTo(PermissionName::CouriersApprove->value))->toBeTrue()
        ->and($operator->hasPermissionTo(PermissionName::UsersManageRoles->value))->toBeFalse();

    foreach ([RoleName::Cliente, RoleName::Entregador, RoleName::Parceiro] as $role) {
        expect(Role::findByName($role->value)->permissions)->toBeEmpty();
    }
});

it('does not take back a permission that was given to a role by hand', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Role::findByName(RoleName::Operador->value)->givePermissionTo(PermissionName::UsersSuspend->value);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::findByName(RoleName::Operador->value)->hasPermissionTo(PermissionName::UsersSuspend->value))->toBeTrue();
});

it('lets one user hold more than one role', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create();

    $user->assignRole(RoleName::Cliente->value, RoleName::Entregador->value);

    expect($user->fresh()->getRoleNames()->sort()->values()->all())->toBe(['cliente', 'entregador']);
});
