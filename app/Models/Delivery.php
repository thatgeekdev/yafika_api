<?php

namespace App\Models;

use App\Enums\DeliveryFailureReason;
use App\Enums\DeliveryStatus;
use Carbon\CarbonInterface;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $courier_id
 * @property DeliveryStatus $status
 * @property CarbonInterface|null $offered_at
 * @property CarbonInterface|null $assigned_at
 * @property CarbonInterface|null $arrived_store_at
 * @property CarbonInterface|null $picked_up_at
 * @property CarbonInterface|null $arrived_destination_at
 * @property CarbonInterface|null $delivered_at
 * @property CarbonInterface|null $failed_at
 * @property CarbonInterface|null $cancelled_at
 * @property string|null $code_encrypted
 * @property int $code_attempts
 * @property CarbonInterface|null $code_locked_at
 * @property CarbonInterface|null $code_expires_at
 * @property DeliveryFailureReason|null $failure_reason
 * @property string|null $failure_note
 * @property CarbonInterface $created_at
 */
class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @var list<string> */
    protected $hidden = ['code_encrypted'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'failure_reason' => DeliveryFailureReason::class,
            'offered_at' => 'immutable_datetime',
            'assigned_at' => 'immutable_datetime',
            'arrived_store_at' => 'immutable_datetime',
            'picked_up_at' => 'immutable_datetime',
            'arrived_destination_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'code_locked_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return HasMany<DeliveryOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(DeliveryOffer::class);
    }
}
