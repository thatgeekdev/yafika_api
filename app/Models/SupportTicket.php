<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $order_id
 * @property TicketCategory $category
 * @property string $description
 * @property TicketStatus $status
 * @property string|null $resolution
 * @property int|null $handled_by
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class SupportTicket extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'status' => TicketStatus::class,
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<SupportTicketNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(SupportTicketNote::class, 'ticket_id');
    }
}
