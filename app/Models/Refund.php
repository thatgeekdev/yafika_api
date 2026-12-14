<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payment_id
 * @property int $order_id
 * @property int $requested_by
 * @property int $amount_minor
 * @property string $currency
 * @property string $status pending | succeeded | failed
 * @property string $reason
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string|null $provider_reference
 * @property string|null $failure_code
 * @property CarbonInterface $created_at
 */
class Refund extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
