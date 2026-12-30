<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone E.164, e.g. +258841234567
 * @property string|null $email
 * @property UserStatus $status
 * @property string|null $avatar_path
 * @property \Illuminate\Support\Carbon|null $phone_verified_at
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
#[Fillable(['name', 'phone', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * New accounts are active unless a flow (courier onboarding) says otherwise.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    /**
     * Quem entra em cada painel. /admin: só a equipa (operador e admin).
     * /parceiro: só quem pertence a uma loja. Contas suspensas nunca entram.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->hasAnyRole(array_map(fn (RoleName $role) => $role->value, RoleName::staff())),
            'parceiro' => $this->storeMemberships()->exists(),
            default => false,
        };
    }

    /**
     * As lojas de que esta conta é membro (o painel /parceiro mostra só estas).
     *
     * @return Collection<int, Store>
     */
    public function getTenants(Panel $panel): Collection
    {
        return Store::query()->whereIn('id', $this->storeMemberships()->select('store_id'))->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Store && $this->storeMemberships()->where('store_id', $tenant->getKey())->exists();
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * @return HasMany<StoreMember, $this>
     */
    public function storeMemberships(): HasMany
    {
        return $this->hasMany(StoreMember::class);
    }

    /**
     * O papel desta conta na loja, ou null se não pertence à loja.
     */
    public function roleInStore(Store $store): ?StoreMemberRole
    {
        return $this->storeMemberships()->where('store_id', $store->id)->first()?->role;
    }

    /**
     * @return HasOne<CourierProfile, $this>
     */
    public function courierProfile(): HasOne
    {
        return $this->hasOne(CourierProfile::class);
    }

    /**
     * Só recebe entregas quem tem o papel de entregador, a candidatura aprovada
     * e a conta activa. Um entregador pendente ou rejeitado nunca é escolhido.
     */
    public function canReceiveDeliveries(): bool
    {
        return $this->status === UserStatus::Active
            && $this->hasRole(RoleName::Entregador->value)
            && $this->courierProfile?->isApproved() === true;
    }

    /**
     * Blocks the account and signs it out of every device at once.
     */
    public function suspend(): void
    {
        $this->status = UserStatus::Suspended;
        $this->save();

        $this->tokens()->delete();
    }

    public function reactivate(): void
    {
        $this->status = UserStatus::Active;
        $this->save();
    }
}
