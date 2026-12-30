<?php

use App\Enums\RoleName;
use App\Models\CourierProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('does not send deliveries to a courier whose application is pending', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::Entregador->value);
    CourierProfile::factory()->for($user)->create();

    expect($user->fresh()->canReceiveDeliveries())->toBeFalse();
});

it('does not send deliveries to a rejected courier', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::Entregador->value);
    CourierProfile::factory()->for($user)->rejected()->create();

    expect($user->fresh()->canReceiveDeliveries())->toBeFalse();
});

it('does not send deliveries to someone with no application or no courier role', function () {
    $noProfile = User::factory()->create();
    $noProfile->assignRole(RoleName::Entregador->value);

    $noRole = User::factory()->create();
    CourierProfile::factory()->for($noRole)->approved()->create();

    expect($noProfile->fresh()->canReceiveDeliveries())->toBeFalse()
        ->and($noRole->fresh()->canReceiveDeliveries())->toBeFalse();
});

it('sends deliveries to an approved courier with an active account', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::Entregador->value);
    CourierProfile::factory()->for($user)->approved()->create();

    expect($user->fresh()->canReceiveDeliveries())->toBeTrue();
});

it('stops sending deliveries when the account is suspended', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::Entregador->value);
    CourierProfile::factory()->for($user)->approved()->create();

    $user->suspend();

    expect($user->fresh()->canReceiveDeliveries())->toBeFalse();
});

it('keeps the database consistent: a bicycle with a plate or a rejection without reason is refused', function () {
    expect(fn () => CourierProfile::factory()->bicycle()->create(['plate' => 'ABC 123 MC']))
        ->toThrow(Illuminate\Database\QueryException::class);

    expect(fn () => CourierProfile::factory()->rejected('x')->create(['rejection_reason' => null]))
        ->toThrow(Illuminate\Database\QueryException::class);
});
