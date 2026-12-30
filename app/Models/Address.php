<?php

namespace App\Models;

use Database\Factories\AddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Morada de entrega de um cliente.
 *
 * @property int $id
 * @property int $user_id
 * @property string $label Casa, Trabalho…
 * @property string $neighborhood
 * @property string $reference_point
 * @property string|null $instructions
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_default
 */
#[Fillable(['label', 'neighborhood', 'reference_point', 'instructions', 'latitude', 'longitude'])]
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
