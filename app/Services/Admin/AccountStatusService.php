<?php

namespace App\Services\Admin;

use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Suspender e reactivar contas, sempre com auditoria.
 */
class AccountStatusService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function suspend(User $target, User $actor, string $reason): void
    {
        $this->guard($target, $actor);

        DB::transaction(function () use ($target, $actor, $reason): void {
            $before = ['status' => $target->status->value];

            $target->suspend();

            $this->audit->record('user.suspended', $target, $before, ['status' => $target->status->value, 'reason' => $reason], $actor);
        });
    }

    public function reactivate(User $target, User $actor): void
    {
        $this->guard($target, $actor);

        DB::transaction(function () use ($target, $actor): void {
            $before = ['status' => $target->status->value];

            $target->reactivate();

            $this->audit->record('user.reactivated', $target, $before, ['status' => UserStatus::Active->value], $actor);
        });
    }

    private function guard(User $target, User $actor): void
    {
        if (! $actor->can(PermissionName::UsersSuspend->value)) {
            throw new AuthorizationException('Sem permissão para suspender ou reactivar contas.');
        }

        if ($target->is($actor)) {
            throw new AuthorizationException('Não pode alterar o estado da própria conta.');
        }
    }
}
