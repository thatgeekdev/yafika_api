<?php

namespace App\Filament\Support;

use App\Enums\PermissionName;
use App\Enums\StoreMemberRole;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * De que lojas e com que valores um dashboard fala, conforme quem o abre:
 *
 * - admin: a plataforma toda (valores da Yafika só com permissão de liquidações);
 * - store: a loja actual do /parceiro (valores financeiros só ao dono);
 * - partner: as lojas de que o utilizador é dono, todas ou a que escolher no filtro.
 */
final class DashboardScope
{
    public const ADMIN = 'admin';

    public const STORE = 'store';

    public const PARTNER = 'partner';

    /**
     * @param  array<string, mixed>|null  $filters
     * @return list<int>|null nulo é a plataforma toda
     */
    public static function storeIds(string $scope, ?array $filters = null): ?array
    {
        if ($scope === self::ADMIN) {
            return auth()->user()?->can(PermissionName::OrdersMonitor->value) === true ? null : [];
        }

        if ($scope === self::STORE) {
            $tenant = Filament::getTenant();

            return $tenant instanceof Store && self::isMember($tenant) ? [$tenant->id] : [];
        }

        $owned = self::ownedStoreIds(auth()->user());
        $chosen = $filters['store'] ?? null;

        if (filled($chosen) && $chosen !== 'all' && in_array((int) $chosen, $owned, true)) {
            return [(int) $chosen];
        }

        return $owned;
    }

    /** Se pode ver dinheiro da Yafika e das comissões (receita, comissão devida, liquidações). */
    public static function canSeeMoney(string $scope): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return match ($scope) {
            self::ADMIN => $user->can(PermissionName::SettlementsManage->value),
            self::STORE => ($tenant = Filament::getTenant()) instanceof Store && self::isOwner($tenant, $user),
            default => self::ownedStoreIds($user) !== [],
        };
    }

    /**
     * @return list<int>
     */
    public static function ownedStoreIds(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return StoreMember::query()
            ->where('user_id', $user->id)
            ->where('role', StoreMemberRole::Owner->value)
            ->pluck('store_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<string, string> id => nome, para o filtro "Loja"
     */
    public static function ownedStoreOptions(?User $user): array
    {
        return Store::query()->whereIn('id', self::ownedStoreIds($user))->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function isMember(Store $store): bool
    {
        $user = auth()->user();

        return $user !== null && StoreMember::query()->where('store_id', $store->id)->where('user_id', $user->id)->exists();
    }

    private static function isOwner(Store $store, User $user): bool
    {
        return StoreMember::query()->where('store_id', $store->id)->where('user_id', $user->id)->where('role', StoreMemberRole::Owner->value)->exists();
    }
}
