<?php

namespace App\Services\Admin;

use App\Enums\RoleName;
use App\Enums\StoreMemberRole;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Liga contas existentes às lojas. Nunca cria contas nem mexe em palavras-passe:
 * o parceiro cria a conta na app, a equipa define o e-mail (login do painel)
 * em Utilizadores e só depois o liga à loja.
 */
class StoreMemberService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws InvalidArgumentException com a mensagem que a equipa deve ler
     */
    public function add(Store $store, string $phone, StoreMemberRole $role, User $actor): StoreMember
    {
        $normalised = PhoneNumber::normalize($phone);

        if ($normalised === null) {
            throw new InvalidArgumentException('Indique um telefone de Moçambique válido, por exemplo 84 123 4567.');
        }

        $user = User::query()->where('phone', $normalised)->first();

        if ($user === null) {
            throw new InvalidArgumentException('Não existe nenhuma conta com este número. Peça à pessoa para criar conta na app Yafika e tente de novo.');
        }

        if (! $user->isActive()) {
            throw new InvalidArgumentException('Esta conta não está activa.');
        }

        if (blank($user->email)) {
            throw new InvalidArgumentException('Esta conta ainda não tem e-mail, que é o login do painel. Defina-o primeiro em Pessoas → Utilizadores.');
        }

        if (StoreMember::query()->where('store_id', $store->id)->where('user_id', $user->id)->exists()) {
            throw new InvalidArgumentException('Esta pessoa já faz parte desta loja.');
        }

        return DB::transaction(function () use ($store, $user, $role, $actor): StoreMember {
            $member = (new StoreMember)->forceFill([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'role' => $role->value,
            ]);
            $member->save();

            if (! $user->hasRole(RoleName::Parceiro->value)) {
                $user->assignRole(RoleName::Parceiro->value);
            }

            $this->audit->record('store_member.added', $member, [], ['store_id' => $store->id, 'user_id' => $user->id, 'role' => $role->value], $actor);

            return $member;
        });
    }

    public function changeRole(StoreMember $member, StoreMemberRole $role, User $actor): void
    {
        DB::transaction(function () use ($member, $role, $actor): void {
            $before = ['role' => $member->role->value];

            if ($member->role === StoreMemberRole::Owner && $role !== StoreMemberRole::Owner) {
                $this->assertNotLastOwner($member);
            }

            $member->forceFill(['role' => $role->value])->save();

            $this->audit->record('store_member.role_changed', $member, $before, ['role' => $role->value], $actor);
        });
    }

    public function remove(StoreMember $member, User $actor): void
    {
        DB::transaction(function () use ($member, $actor): void {
            if ($member->role === StoreMemberRole::Owner) {
                $this->assertNotLastOwner($member);
            }

            $before = ['store_id' => $member->store_id, 'user_id' => $member->user_id, 'role' => $member->role->value];
            $userId = $member->user_id;

            $this->audit->record('store_member.removed', $member, $before, [], $actor);
            $member->delete();

            // Sem lojas, a conta deixa de ser de parceiro (continua a ser cliente).
            if (! StoreMember::query()->where('user_id', $userId)->exists()) {
                User::query()->find($userId)?->removeRole(RoleName::Parceiro->value);
            }
        });
    }

    private function assertNotLastOwner(StoreMember $member): void
    {
        $others = StoreMember::query()
            ->where('store_id', $member->store_id)
            ->where('role', StoreMemberRole::Owner->value)
            ->whereKeyNot($member->getKey())
            ->exists();

        if (! $others) {
            throw new InvalidArgumentException('A loja tem de ter pelo menos um dono.');
        }
    }
}
