<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('cria um administrador que pode entrar no painel', function () {
    $this->artisan('staff:create', ['role' => 'admin', 'name' => 'Ana', 'phone' => '841234567', 'email' => 'ana@exemplo.test'])
        ->expectsQuestion('Palavra-passe (mínimo 12 caracteres)', 'uma-palavra-passe-longa')
        ->expectsQuestion('Repita a palavra-passe', 'uma-palavra-passe-longa')
        ->assertExitCode(0);

    $user = User::query()->where('email', 'ana@exemplo.test')->firstOrFail();

    expect($user->hasRole(RoleName::Admin->value))->toBeTrue()
        ->and($user->phone)->toBe('+258841234567')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($user->password)->not->toBe('uma-palavra-passe-longa');
});

it('recusa papéis que não são do pessoal', function () {
    $this->artisan('staff:create', ['role' => 'cliente', 'name' => 'Ana', 'phone' => '841234567', 'email' => 'ana@exemplo.test'])
        ->assertExitCode(1);

    expect(User::query()->count())->toBe(0);
});

it('recusa palavra-passe curta ou diferente na repetição', function () {
    $this->artisan('staff:create', ['role' => 'operador', 'name' => 'Ana', 'phone' => '841234567', 'email' => 'ana@exemplo.test'])
        ->expectsQuestion('Palavra-passe (mínimo 12 caracteres)', 'curta')
        ->assertExitCode(1);

    $this->artisan('staff:create', ['role' => 'operador', 'name' => 'Ana', 'phone' => '841234567', 'email' => 'ana@exemplo.test'])
        ->expectsQuestion('Palavra-passe (mínimo 12 caracteres)', 'uma-palavra-passe-longa')
        ->expectsQuestion('Repita a palavra-passe', 'outra-palavra-passe-longa')
        ->assertExitCode(1);

    expect(User::query()->count())->toBe(0);
});

it('não cria uma conta repetida', function () {
    User::factory()->create(['email' => 'ana@exemplo.test']);

    $this->artisan('staff:create', ['role' => 'admin', 'name' => 'Ana', 'phone' => '841234567', 'email' => 'ana@exemplo.test'])
        ->assertExitCode(1);
});
