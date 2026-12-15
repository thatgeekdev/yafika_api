<?php

namespace App\Models;

use App\Enums\PartnerStatus;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Empresa parceira. Pode ter várias lojas.
 *
 * @property int $id
 * @property string $name
 * @property string|null $nuit
 * @property PartnerStatus $status
 * @property int|null $commission_bps Pontos-base (1000 = 10 %); vazio até ser definido.
 */
#[Fillable(['name', 'nuit', 'status', 'commission_bps'])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PartnerStatus::class,
            'commission_bps' => 'integer',
        ];
    }

    /**
     * @return HasMany<Store, $this>
     */
    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function isActive(): bool
    {
        return $this->status === PartnerStatus::Active;
    }
}
