<?php

namespace App\Services\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Não depende só do callback: consulta no fornecedor os pagamentos electrónicos
 * ainda pendentes há alguns minutos e aplica o resultado pelo mesmo caminho dos
 * webhooks. Se o fornecedor não responder, tenta na próxima volta.
 */
class PaymentReconciliationService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentSettlementService $settlement,
    ) {}

    /**
     * @return array{checked: int, updated: int, errors: int}
     */
    public function run(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $cutoff = $now->copy()->subMinutes((int) config('payments.reconcile_after_minutes'));

        $result = ['checked' => 0, 'updated' => 0, 'errors' => 0];

        Payment::query()
            ->whereIn('status', [PaymentAttemptStatus::Pending->value, PaymentAttemptStatus::Created->value])
            ->where('provider', '<>', 'cash')
            ->whereNotNull('provider_reference')
            ->where('created_at', '<=', $cutoff)
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $cutoff))
            ->orderBy('id')
            ->chunkById(100, function ($payments) use (&$result): void {
                foreach ($payments as $payment) {
                    $gateway = $this->gateways->byProvider($payment->provider);

                    if ($gateway === null) {
                        continue;
                    }

                    $result['checked']++;

                    try {
                        $remote = $gateway->status($payment);
                    } catch (Throwable $e) {
                        Log::warning('Reconciliação: fornecedor sem resposta.', ['payment_id' => $payment->id, 'error' => $e::class]);
                        $result['errors']++;

                        continue;
                    }

                    $outcome = $this->settlement->apply($payment->id, $remote->status, failureCode: $remote->failureCode);

                    if ($outcome === PaymentSettlementService::APPLIED) {
                        $result['updated']++;
                    }
                }
            });

        return $result;
    }
}
