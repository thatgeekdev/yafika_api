<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pedido de um cliente a uma loja. Valores em centavos, copiados no momento
 * do pedido; o número legível (YF-000123) é gerado pela base de dados.
 *
 * @property int $id
 * @property string $number
 * @property int $user_id
 * @property int $store_id
 * @property string $delivery_quote_id
 * @property int $delivery_pricing_rule_id
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property PaymentMethod $payment_method
 * @property string $currency
 * @property int $items_subtotal_minor
 * @property int $delivery_fee_minor
 * @property int $total_minor
 * @property int|null $commission_bps
 * @property int|null $commission_minor
 * @property int|null $store_amount_minor
 * @property int $courier_amount_minor
 * @property string $destination_latitude
 * @property string $destination_longitude
 * @property string $destination_neighborhood
 * @property string $destination_reference_point
 * @property string|null $destination_instructions
 * @property int $distance_m
 * @property string|null $customer_notes
 * @property int|null $estimated_prep_minutes
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonInterface $placed_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $ready_at
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $cancelled_at
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $guarded = ['id', 'number'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'placed_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * Pedidos das lojas de que a conta é membro: a base de qualquer lista do parceiro.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereIn('store_id', StoreMember::query()->where('user_id', $user->id)->select('store_id'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<DeliveryQuote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(DeliveryQuote::class, 'delivery_quote_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentPart, $this>
     */
    public function paymentParts(): HasMany
    {
        return $this->hasMany(PaymentPart::class)->orderBy('id');
    }

    /**
     * @return HasMany<Receipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderBy('id');
    }

    public function isDirectPayment(): bool
    {
        return $this->payment_method === PaymentMethod::Direct;
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * A entrega em curso, ou a mais recente se já terminou.
     *
     * @return HasOne<Delivery, $this>
     */
    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class)->latestOfMany();
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }
}
