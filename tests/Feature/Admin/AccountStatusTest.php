<?php

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AccountStatusService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::Admin->value);
    $this->service = app(AccountStatusService::class);
});

it('suspends and reactivates an account, logging both with the reason', function () {
    $target = User::factory()->create();
    $target->createToken('telemovel');

    $this->service->suspend($target, $this->admin, 'Reclamações repetidas.');

    expect($target->fresh()->status)->toBe(UserStatus::Suspended)
        ->and($target->tokens()->count())->toBe(0);

    $this->service->reactivate($target->fresh(), $this->admin);

    expect($target->fresh()->status)->toBe(UserStatus::Active);

    $suspended = AuditLog::query()->where('action', 'user.suspended')->sole();
    expect($suspended->after['reason'])->toBe('Reclamações repetidas.')
        ->and($suspended->before['status'])->toBe('active')
        ->and(AuditLog::query()->where('action', 'user.reactivated')->count())->toBe(1);
});

it('refuses an operator, who may view users but not suspend them', function () {
    $operator = User::factory()->create();
    $operator->assignRole(RoleName::Operador->value);
    $target = User::factory()->create();

    expect(fn () => $this->service->suspend($target, $operator, 'x'))->toThrow(AuthorizationException::class);

    expect($target->fresh()->status)->toBe(UserStatus::Active)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('does not let an admin suspend their own account', function () {
    expect(fn () => $this->service->suspend($this->admin, $this->admin, 'x'))->toThrow(AuthorizationException::class);

    expect($this->admin->fresh()->status)->toBe(UserStatus::Active);
});
