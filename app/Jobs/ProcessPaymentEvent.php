<?php

namespace App\Jobs;

use App\Enums\PaymentAttemptStatus;
use App\Models\PaymentEvent;
use App\Services\Payments\PaymentSettlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Processa um evento de pagamento já guardado. Repetir é seguro: o resultado
 * fica no evento e a aplicação do estado é idempotente.
 */
class ProcessPaymentEvent implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $eventId) {}

    public function handle(PaymentSettlementService $settlement): void
    {
        $event = PaymentEvent::query()->find($this->eventId);

        if ($event === null || $event->processed_at !== null || $event->payment_id === null) {
            return;
        }

        $status = PaymentAttemptStatus::tryFrom((string) ($event->payload['status'] ?? ''));

        if ($status === null) {
            $event->forceFill(['processed_at' => now(), 'outcome' => 'unknown_status'])->save();

            return;
        }

        $outcome = $settlement->apply(
            $event->payment_id,
            $status,
            isset($event->payload['amount_minor']) ? (int) $event->payload['amount_minor'] : null,
            isset($event->payload['currency']) ? (string) $event->payload['currency'] : null,
        );

        $event->forceFill(['processed_at' => now(), 'outcome' => $outcome])->save();
    }
}
