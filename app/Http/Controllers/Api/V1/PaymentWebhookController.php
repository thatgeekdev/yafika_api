<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessPaymentEvent;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/v1/webhooks/payments/{provider} — rota pública do fornecedor.
 *
 * - Sem assinatura válida não se guarda nem se altera nada (401): um evento falso
 *   com um id real não pode bloquear o evento verdadeiro.
 * - Cada evento autêntico guarda-se uma só vez; repetições respondem 200 sem fazer nada.
 * - O estado só muda no processamento (fila), que confirma referência, montante e moeda.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentGatewayManager $gateways): JsonResponse
    {
        $gateway = $gateways->byProvider($provider);

        if ($gateway === null) {
            throw new ApiException('not_found', 'Recurso não encontrado.', 404);
        }

        $headers = array_map(static fn (array $values) => (string) ($values[0] ?? ''), $request->headers->all());

        $event = $gateway->parseWebhook($request->getContent(), $headers);

        if ($event === null) {
            throw new ApiException('invalid_webhook', 'Pedido inválido.', 400);
        }

        if (! $event->authentic) {
            Log::warning('Webhook de pagamento com assinatura inválida.', ['provider' => $provider, 'ip' => $request->ip()]);

            throw new ApiException('invalid_signature', 'Assinatura inválida.', 401);
        }

        $payment = $event->providerReference === null
            ? null
            : Payment::query()->where('provider', $gateway->provider())->where('provider_reference', $event->providerReference)->first();

        try {
            $stored = DB::transaction(fn () => PaymentEvent::query()->create([
                'payment_id' => $payment?->id,
                'provider' => $gateway->provider(),
                'provider_event_id' => $event->providerEventId,
                'type' => $event->type,
                'payload' => $event->payload,
                'authentic' => true,
                'received_at' => now(),
                'outcome' => $payment === null ? 'unknown_payment' : null,
                'processed_at' => $payment === null ? now() : null,
            ]));
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse(['data' => ['received' => true, 'duplicate' => true]]);
        }

        if ($payment !== null) {
            ProcessPaymentEvent::dispatch($stored->id);
        }

        return new JsonResponse(['data' => ['received' => true]]);
    }
}
