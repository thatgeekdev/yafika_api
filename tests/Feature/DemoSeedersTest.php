<?php

use App\Enums\CourierStatus;
use App\Models\CourierProfile;
use App\Models\StoreMember;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CitySeeder;
use Database\Seeders\DemoOperationsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed([CitySeeder::class, CategorySeeder::class, DemoOperationsSeeder::class]);
});

it('cria uma conta de teste para cada situação', function () {
    expect(User::query()->where('phone', 'like', '+25884000%')->count())->toBe(11)
        ->and(User::query()->where('phone', '+258840000007')->value('status'))->toBe(App\Enums\UserStatus::Suspended)
        ->and(CourierProfile::query()->where('status', CourierStatus::Pending->value)->count())->toBe(1)
        ->and(CourierProfile::query()->where('status', CourierStatus::Rejected->value)->count())->toBe(1)
        ->and(CourierProfile::query()->where('status', CourierStatus::Approved->value)->count())->toBe(1);
});

it('todas as contas usam a palavra-passe de demonstração', function () {
    $user = User::query()->where('phone', '+258840000003')->firstOrFail();

    expect(Hash::check(config('app.demo_password'), $user->password))->toBeTrue();
});

it('a equipa entra no /admin e os parceiros no /parceiro', function () {
    $admin = Filament::getPanel('admin');
    $parceiro = Filament::getPanel('parceiro');

    expect(User::where('email', 'operador@yafika.test')->first()->canAccessPanel($admin))->toBeTrue()
        ->and(User::where('email', 'admin@yafika.test')->first()->canAccessPanel($admin))->toBeTrue()
        ->and(User::where('email', 'parceiro@yafika.test')->first()->canAccessPanel($parceiro))->toBeTrue()
        ->and(User::where('email', 'funcionario@yafika.test')->first()->canAccessPanel($parceiro))->toBeTrue()
        ->and(User::where('phone', '+258840000001')->first()->canAccessPanel($admin))->toBeFalse();
});

it('é repetível sem duplicar nada', function () {
    $this->seed(DemoOperationsSeeder::class);

    expect(User::query()->where('phone', 'like', '+25884000%')->count())->toBe(11)
        ->and(StoreMember::query()->count())->toBeGreaterThanOrEqual(2);
});

it('corre também em produção, para servidores de teste publicados como produção', function () {
    app()->detectEnvironment(fn () => 'production');

    // Directamente: o comando db:seed pede confirmação em produção (o --force dispensa-a).
    (new DemoOperationsSeeder)->setContainer($this->app)->run();

    expect(User::query()->where('phone', '+258840000003')->exists())->toBeTrue();
});
