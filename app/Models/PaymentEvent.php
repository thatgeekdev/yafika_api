<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O que um fornecedor nos enviou sobre um pagamento. Guardado uma só vez.
 *
 * @property int $id
 * @property int|null $payment_id
 * @property string $provider
 * @property string $provider_event_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property bool $authentic
 * @property CarbonInterface $received_at
 * @property CarbonInterface|null $processed_at
 * @property string|null $outcome
 */
class PaymentEvent extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'authentic' => 'boolean',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
