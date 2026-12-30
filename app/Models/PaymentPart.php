<?php

namespace App\Models;

use App\Enums\PaymentPartKind;
use App\Enums\PaymentPartStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Uma das duas partes do pagamento de um pedido directo.
 *
 * @property int $id
 * @property int $order_id
 * @property PaymentPartKind $kind
 * @property string $payee_type
 * @property int|null $payee_id
 * @property string $method
 * @property int $amount_minor
 * @property string $currency
 * @property PaymentPartStatus $status
 * @property string|null $reference
 * @property CarbonInterface|null $submitted_at
 * @property CarbonInterface|null $confirmed_at
 * @property string|null $rejection_note
 */
class PaymentPart extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PaymentPartKind::class,
            'status' => PaymentPartStatus::class,
            'submitted_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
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
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function methodLabel(): string
    {
        return $this->method === 'cash' ? 'Numerário' : 'M-Pesa';
    }
}
