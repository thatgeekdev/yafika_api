<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lançamento do razão. Só se acrescenta.
 *
 * @property int $id
 * @property string $group_id
 * @property int|null $order_id
 * @property string $entry_type
 * @property string $account_type
 * @property int|null $account_id
 * @property string $direction debit | credit
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $description
 * @property CarbonInterface $created_at
 */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
