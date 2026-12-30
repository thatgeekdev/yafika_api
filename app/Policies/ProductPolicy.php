<?php

namespace App\Policies;

use App\Enums\PartnerStatus;
use App\Enums\StoreMemberRole;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;

/**
 * Quem pode ver e mudar o catálogo de uma loja. O produto herda o acesso da
 * sua loja: membro da loja A nunca lê nem altera produtos da loja B.
 *
 * - view, create, update, toggleAvailability: dono ou funcionário
 * - delete: só o dono
 *
 * create recebe a loja: Gate::allows('create', [Product::class, $store]).
 */
class ProductPolicy
{
    public function view(User $user, Product $product): bool
    {
        return $user->roleInStore($product->store) !== null;
    }

    /**
     * Com a loja, decide para essa loja. Sem ela (verificação genérica do painel,
     * que só pergunta "pode criar produtos?") basta ser membro de alguma loja;
     * a loja concreta é sempre confirmada em seguida pelo recurso do painel.
     */
    public function create(User $user, ?Store $store = null): bool
    {
        if ($store === null) {
            return $user->storeMemberships()->exists();
        }

        return $user->roleInStore($store) !== null && $this->writable($store);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->roleInStore($product->store) !== null && $this->writable($product->store);
    }

    public function toggleAvailability(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->roleInStore($product->store) === StoreMemberRole::Owner && $this->writable($product->store);
    }

    private function writable(Store $store): bool
    {
        return $store->partner->status !== PartnerStatus::Suspended;
    }
}
