<?php

use App\Enums\CourierStatus;
use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\CourierProfile;
use App\Models\User;
use App\Services\Admin\CourierApprovalService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->operator = User::factory()->create();
    $this->operator->assignRole(RoleName::Operador->value);
    $this->service = app(CourierApprovalService::class);
});

it('approves a pending courier, gives the role and records it in the audit log', function () {
    $applicant = User::factory()->create();
    $profile = CourierProfile::factory()->for($applicant)->create();

    $this->service->approve($profile, $this->operator);

    $profile->refresh();
    expect($profile->status)->toBe(CourierStatus::Approved)
        ->and($profile->reviewed_by_id)->toBe($this->operator->id)
        ->and($profile->reviewed_at)->not->toBeNull()
        ->and($applicant->fresh()->hasRole('entregador'))->toBeTrue()
        ->and($applicant->fresh()->canReceiveDeliveries())->toBeTrue();

    $log = AuditLog::query()->where('action', 'courier.approved')->sole();
    expect($log->actor_id)->toBe($this->operator->id)
        ->and($log->subject_type)->toBe($profile->getMorphClass())
        ->and($log->subject_id)->toBe($profile->id)
        ->and($log->before['status'])->toBe('pending')
        ->and($log->after['status'])->toBe('approved')
        ->and($log->created_at)->not->toBeNull();
});

it('rejects with a reason, keeps the courier without the role and records it', function () {
    $applicant = User::factory()->create();
    $profile = CourierProfile::factory()->for($applicant)->create();

    $this->service->reject($profile, $this->operator, 'Fotografia do documento ilegível.');

    $profile->refresh();
    expect($profile->status)->toBe(CourierStatus::Rejected)
        ->and($profile->rejection_reason)->toBe('Fotografia do documento ilegível.')
        ->and($applicant->fresh()->hasRole('entregador'))->toBeFalse()
        ->and($applicant->fresh()->canReceiveDeliveries())->toBeFalse();

    $log = AuditLog::query()->where('action', 'courier.rejected')->sole();
    expect($log->after['rejection_reason'])->toBe('Fotografia do documento ilegível.');
});

it('requires a reason to reject', function () {
    $profile = CourierProfile::factory()->create();

    expect(fn () => $this->service->reject($profile, $this->operator, '   '))
        ->toThrow(ApiException::class);

    expect($profile->fresh()->status)->toBe(CourierStatus::Pending)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('refuses someone without the permission, and leaves no trace', function () {
    $customer = User::factory()->create();
    $customer->assignRole(RoleName::Cliente->value);
    $profile = CourierProfile::factory()->create();

    expect(fn () => $this->service->approve($profile, $customer))->toThrow(AuthorizationException::class);

    expect($profile->fresh()->status)->toBe(CourierStatus::Pending)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('does not let anyone approve their own application', function () {
    $this->operator->assignRole(RoleName::Admin->value);
    $profile = CourierProfile::factory()->for($this->operator)->create();

    expect(fn () => $this->service->approve($profile, $this->operator))->toThrow(AuthorizationException::class);
});

it('only decides pending applications', function (CourierStatus $status) {
    $profile = CourierProfile::factory()->state(['status' => $status->value, 'rejection_reason' => 'x'])->create();

    expect(fn () => $this->service->approve($profile, $this->operator))->toThrow(ApiException::class);
})->with([CourierStatus::Approved, CourierStatus::Rejected]);

it('rolls everything back when the audit log cannot be written', function () {
    $applicant = User::factory()->create();
    $profile = CourierProfile::factory()->for($applicant)->create();

    // Força a falha da auditoria: acção maior do que a coluna permite.
    $audit = Mockery::mock(App\Services\Admin\AuditLogger::class);
    $audit->shouldReceive('record')->andThrow(new RuntimeException('falha na auditoria'));

    expect(fn () => (new CourierApprovalService($audit))->approve($profile, $this->operator))
        ->toThrow(RuntimeException::class);

    expect($profile->fresh()->status)->toBe(CourierStatus::Pending)
        ->and($applicant->fresh()->hasRole('entregador'))->toBeFalse();
});

it('lets the owner and the reviewers see an application, and only reviewers decide', function () {
    $applicant = User::factory()->create();
    $stranger = User::factory()->create();
    $profile = CourierProfile::factory()->for($applicant)->create();

    expect(Gate::forUser($applicant)->allows('view', $profile))->toBeTrue()
        ->and(Gate::forUser($stranger)->allows('view', $profile))->toBeFalse()
        ->and(Gate::forUser($this->operator)->allows('view', $profile))->toBeTrue()
        ->and(Gate::forUser($applicant)->allows('review', $profile))->toBeFalse()
        ->and(Gate::forUser($stranger)->allows('review', $profile))->toBeFalse()
        ->and(Gate::forUser($this->operator)->allows('review', $profile))->toBeTrue();
});
