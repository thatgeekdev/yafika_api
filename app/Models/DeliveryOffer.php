<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $delivery_id
 * @property int $courier_id
 * @property int|null $offered_by
 * @property OfferStatus $status
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $responded_at
 */
class DeliveryOffer extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'expires_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    public function isExpiredAt(CarbonInterface $now): bool
    {
        return $now->greaterThanOrEqualTo($this->expires_at);
    }
}
