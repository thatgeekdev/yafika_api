<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Comprovativo de pagamento. Registo financeiro: nunca se edita nem se apaga.
 *
 * @property int $id
 * @property string $number
 * @property int $order_id
 * @property int $payment_part_id
 * @property string $kind
 * @property string $order_number
 * @property int $store_id
 * @property string $payer_name
 * @property string|null $payer_phone
 * @property string $payee_name
 * @property string|null $payee_phone
 * @property int $amount_minor
 * @property string $currency
 * @property string $method
 * @property string|null $reference
 * @property list<array<string, mixed>>|null $lines
 * @property CarbonInterface $issued_at
 */
class Receipt extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Os comprovativos não se alteram.'));
        static::deleting(fn () => throw new LogicException('Os comprovativos não se apagam.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'issued_at' => 'immutable_datetime',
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
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function kindLabel(): string
    {
        return $this->kind === 'products' ? 'Pagamento dos produtos' : 'Pagamento da entrega';
    }

    public function methodLabel(): string
    {
        return $this->method === 'cash' ? 'Numerário' : 'M-Pesa';
    }
}
