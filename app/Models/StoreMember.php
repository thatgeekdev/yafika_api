<?php

namespace App\Models;

use App\Enums\StoreMemberRole;
use Database\Factories\StoreMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma pessoa numa loja. Uma conta pode estar em várias lojas.
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property StoreMemberRole $role
 */
#[Fillable(['store_id', 'user_id', 'role'])]
class StoreMember extends Model
{
    /** @use HasFactory<StoreMemberFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => StoreMemberRole::class,
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
