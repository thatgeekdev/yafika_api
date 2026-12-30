<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recebimento de comissão: a loja pagou à Yafika (payment) ou foi estornado (reversal).
 * Só se acrescenta.
 *
 * @property int $id
 * @property int $store_id
 * @property string $kind
 * @property int|null $reverses_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $method
 * @property string|null $reference
 * @property string|null $note
 * @property CarbonInterface $paid_at
 * @property int $registered_by
 * @property CarbonInterface $created_at
 */
class CommissionPayment extends Model
{
    public const UPDATED_AT = null;

    public const KIND_PAYMENT = 'payment';

    public const KIND_REVERSAL = 'reversal';

    public const METHODS = [
        'mpesa' => 'M-Pesa',
        'transfer' => 'Transferência bancária',
        'cash' => 'Numerário',
    ];

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
