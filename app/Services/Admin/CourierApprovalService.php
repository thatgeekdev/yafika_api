<?php

namespace App\Services\Admin;

use App\Enums\CourierStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Exceptions\ApiException;
use App\Models\CourierProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Aprovação e rejeição de entregadores pela equipa Yafika.
 *
 * Regras: só quem tem a permissão couriers.approve; ninguém aprova a própria
 * candidatura; só candidaturas pendentes; cada decisão fica na auditoria,
 * na mesma transacção.
 */
class CourierApprovalService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(CourierProfile $profile, User $reviewer): CourierProfile
    {
        $this->guard($profile, $reviewer);

        return DB::transaction(function () use ($profile, $reviewer): CourierProfile {
            $before = $this->snapshot($profile);

            $profile->forceFill([
                'status' => CourierStatus::Approved,
                'rejection_reason' => null,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $profile->user->assignRole(Role::findOrCreate(RoleName::Entregador->value));

            $this->audit->record('courier.approved', $profile, $before, $this->snapshot($profile), $reviewer);

            return $profile;
        });
    }

    public function reject(CourierProfile $profile, User $reviewer, string $reason): CourierProfile
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new ApiException('reason_required', 'Indique o motivo da rejeição.', 422);
        }

        $this->guard($profile, $reviewer);

        return DB::transaction(function () use ($profile, $reviewer, $reason): CourierProfile {
            $before = $this->snapshot($profile);

            $profile->forceFill([
                'status' => CourierStatus::Rejected,
                'rejection_reason' => mb_substr($reason, 0, 500),
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->record('courier.rejected', $profile, $before, $this->snapshot($profile), $reviewer);

            return $profile;
        });
    }

    private function guard(CourierProfile $profile, User $reviewer): void
    {
        if (! $reviewer->can(PermissionName::CouriersApprove->value)) {
            throw new AuthorizationException('Sem permissão para aprovar entregadores.');
        }

        if ($profile->user_id === $reviewer->id) {
            throw new AuthorizationException('Ninguém aprova a própria candidatura.');
        }

        if ($profile->status !== CourierStatus::Pending) {
            throw new ApiException('invalid_state', 'Esta candidatura já foi decidida.', 409);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CourierProfile $profile): array
    {
        return [
            'status' => $profile->status->value,
            'vehicle_type' => $profile->vehicle_type->value,
            'rejection_reason' => $profile->rejection_reason,
            'reviewed_by_id' => $profile->reviewed_by_id,
        ];
    }
}
