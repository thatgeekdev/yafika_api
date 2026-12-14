<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DeliveryQuoteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cotação de entrega e itens, com preços copiados e validade curta.
 *
 * @property string $id
 * @property int $user_id
 * @property int $store_id
 * @property int|null $address_id
 * @property int $delivery_pricing_rule_id
 * @property string $currency
 * @property string $destination_latitude
 * @property string $destination_longitude
 * @property string $destination_neighborhood
 * @property string $destination_reference_point
 * @property string|null $destination_instructions
 * @property int $distance_m
 * @property list<array<string, mixed>> $items
 * @property array<string, mixed> $delivery_breakdown
 * @property int $items_subtotal_minor
 * @property int $delivery_fee_minor
 * @property int $total_minor
 * @property CarbonInterface $expires_at
 */
class DeliveryQuote extends Model
{
    /** @use HasFactory<DeliveryQuoteFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'delivery_breakdown' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function isExpiredAt(?CarbonInterface $at = null): bool
    {
        return ($at ?? now())->greaterThanOrEqualTo($this->expires_at);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
