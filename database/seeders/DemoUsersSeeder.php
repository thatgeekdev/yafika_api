<?php

namespace Database\Seeders;

use App\Enums\CourierStatus;
use App\Enums\RoleName;
use App\Models\CourierProfile;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Todas as contas de teste, uma por situação que interessa experimentar.
 * Só em desenvolvimento e staging. A palavra-passe de todas é DEMO_PASSWORD.
 *
 *   php artisan db:seed --class=DemoUsersSeeder
 *
 * Aplicações (telefone):  cliente, entregador, parceiro.
 * Painéis (e-mail):       /admin → operador e admin;  /parceiro → parceiros.
 */
class DemoUsersSeeder extends Seeder
{
    /**
     * @var list<array{phone: string, name: string, role: RoleName|null, email?: string, status?: string, verified?: bool}>
     */
    private const ACCOUNTS = [
        // Clientes
        ['phone' => '+258840000001', 'name' => 'Cliente de Teste', 'role' => RoleName::Cliente],
        ['phone' => '+258840000006', 'name' => 'Cliente Dois', 'role' => RoleName::Cliente],
        ['phone' => '+258840000007', 'name' => 'Cliente Suspenso', 'role' => RoleName::Cliente, 'status' => 'suspended'],
        ['phone' => '+258840000012', 'name' => 'Cliente Por Verificar', 'role' => RoleName::Cliente, 'verified' => false],
        // Equipa Yafika (painel /admin)
        ['phone' => '+258840000002', 'name' => 'Operador de Teste', 'role' => RoleName::Operador, 'email' => 'operador@yafika.test'],
        ['phone' => '+258840000003', 'name' => 'Admin de Teste', 'role' => RoleName::Admin, 'email' => 'admin@yafika.test'],
        // Parceiros (painel /parceiro)
        ['phone' => '+258840000004', 'name' => 'Parceiro de Teste', 'role' => null, 'email' => 'parceiro@yafika.test'],
        ['phone' => '+258840000008', 'name' => 'Funcionário de Loja', 'role' => null, 'email' => 'funcionario@yafika.test'],
        // Entregadores
        ['phone' => '+258840000005', 'name' => 'Entregador de Teste', 'role' => RoleName::Entregador],
        ['phone' => '+258840000010', 'name' => 'Entregador Pendente', 'role' => null],
        ['phone' => '+258840000011', 'name' => 'Entregador Rejeitado', 'role' => null],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Dados de demonstração nunca correm em produção.');
        }

        $this->call(RolesAndPermissionsSeeder::class);

        $password = (string) config('app.demo_password');

        $users = [];
        foreach (self::ACCOUNTS as $account) {
            $users[$account['phone']] = $this->user($account, $password);
        }

        $operator = $users['+258840000002'];

        $this->storeMembers($users);

        $this->courier($users['+258840000005'], CourierStatus::Approved, 'mota', 'ABC 123 MC', $operator);
        $this->courier($users['+258840000010'], CourierStatus::Pending, 'bicicleta', null, null);
        $this->courier($users['+258840000011'], CourierStatus::Rejected, 'mota', 'XYZ 987 MC', $operator, 'Documento ilegível.');
    }

    /**
     * @param  array<string, mixed>  $account
     */
    private function user(array $account, string $password): User
    {
        $user = User::query()->where('phone', $account['phone'])->first() ?? new User([
            'name' => $account['name'],
            'phone' => $account['phone'],
            'email' => $account['email'] ?? null,
            'password' => $password,
        ]);

        if (! $user->exists) {
            $user->forceFill([
                'phone_verified_at' => ($account['verified'] ?? true) ? now() : null,
                'status' => $account['status'] ?? 'active',
            ])->save();
        }

        if (isset($account['email']) && $user->email === null) {
            $user->forceFill(['email' => $account['email']])->save();
        }

        if ($account['role'] !== null && ! $user->hasRole($account['role']->value)) {
            $user->assignRole($account['role']->value);
        }

        return $user;
    }

    /**
     * O parceiro é dono da primeira loja (e da segunda, se existir: serve para testar o multi-loja);
     * o funcionário só da primeira.
     *
     * @param  array<string, User>  $users
     */
    private function storeMembers(array $users): void
    {
        $stores = Store::query()->orderBy('id')->limit(2)->get();

        if ($stores->isEmpty()) {
            return;
        }

        foreach ($stores as $store) {
            $this->member($store, $users['+258840000004'], 'owner');
        }

        $this->member($stores->first(), $users['+258840000008'], 'staff');
    }

    private function member(Store $store, User $user, string $role): void
    {
        if (StoreMember::query()->where('store_id', $store->id)->where('user_id', $user->id)->doesntExist()) {
            (new StoreMember)->forceFill(['store_id' => $store->id, 'user_id' => $user->id, 'role' => $role])->save();
        }
    }

    private function courier(User $user, CourierStatus $status, string $vehicle, ?string $plate, ?User $reviewer, ?string $reason = null): void
    {
        if (CourierProfile::query()->where('user_id', $user->id)->exists()) {
            return;
        }

        (new CourierProfile)->forceFill([
            'user_id' => $user->id,
            'vehicle_type' => $vehicle,
            'plate' => $plate,
            'document_path' => 'demo/documento.jpg',
            'face_path' => 'demo/rosto.jpg',
            'status' => $status,
            'rejection_reason' => $reason,
            'reviewed_by_id' => $reviewer?->id,
            'reviewed_at' => $reviewer !== null ? now() : null,
        ])->save();

        if ($status === CourierStatus::Approved) {
            $user->assignRole(RoleName::Entregador->value);
        }
    }
}
