<?php

namespace App\Services\Payments\Gateways;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentAttemptStatus;
use App\Models\Payment;
use App\Services\Payments\Data\GatewayPayment;
use App\Services\Payments\Data\GatewayRefund;
use App\Services\Payments\Data\PaymentRequest;
use App\Services\Payments\Data\WebhookEvent;
use Illuminate\Support\Str;

/**
 * Fornecedor de mentira para testes e staging: não fala com nenhuma rede.
 * O estado de cada pagamento guarda-se em memória e decide-se com complete(),
 * fail() e expire(); sem decisão, vale PAYMENTS_FAKE_OUTCOME.
 * Nunca configurado em produção.
 */
class FakeGateway implements PaymentGateway
{
    /** @var array<string, PaymentAttemptStatus> */
    private static array $states = [];

    /** @var list<array{reference: string, amount: int, reason: string}> */
    public static array $refunds = [];

    /** Se verdadeiro, a próxima chamada ao fornecedor falha (simula timeout). */
    public static bool $unreachable = false;

    public static function reset(): void
    {
        self::$states = [];
        self::$refunds = [];
        self::$unreachable = false;
    }

    public static function complete(string $reference): void
    {
        self::$states[$reference] = PaymentAttemptStatus::Paid;
    }

    public static function fail(string $reference): void
    {
        self::$states[$reference] = PaymentAttemptStatus::Failed;
    }

    public static function expire(string $reference): void
    {
        self::$states[$reference] = PaymentAttemptStatus::Expired;
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function initiate(PaymentRequest $request): GatewayPayment
    {
        $this->assertReachable();

        $reference = 'FAKE-'.Str::upper(Str::random(12));
        self::$states[$reference] = $this->defaultOutcome();

        return new GatewayPayment(PaymentAttemptStatus::Pending, $reference);
    }

    public function status(Payment $payment): GatewayPayment
    {
        $this->assertReachable();

        $reference = (string) $payment->provider_reference;
        $status = self::$states[$reference] ?? $this->defaultOutcome();

        return new GatewayPayment($status, $reference, $status === PaymentAttemptStatus::Failed ? 'declined' : null);
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): GatewayRefund
    {
        $this->assertReachable();

        self::$refunds[] = ['reference' => (string) $payment->provider_reference, 'amount' => $amountMinor, 'reason' => $reason];

        return new GatewayRefund(true, 'FAKE-RF-'.Str::upper(Str::random(8)));
    }

    public function parseWebhook(string $rawBody, array $headers): ?WebhookEvent
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['event_id'], $data['type'])) {
            return null;
        }

        $expected = self::sign($rawBody);
        $given = $headers['x-fake-signature'] ?? '';

        $status = match ($data['status'] ?? null) {
            'paid' => PaymentAttemptStatus::Paid,
            'failed' => PaymentAttemptStatus::Failed,
            'expired' => PaymentAttemptStatus::Expired,
            'pending' => PaymentAttemptStatus::Pending,
            default => null,
        };

        return new WebhookEvent(
            providerEventId: (string) $data['event_id'],
            type: (string) $data['type'],
            providerReference: isset($data['reference']) ? (string) $data['reference'] : null,
            amountMinor: isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
            currency: isset($data['currency']) ? (string) $data['currency'] : null,
            status: $status,
            authentic: hash_equals($expected, (string) $given),
            payload: array_intersect_key($data, array_flip(['event_id', 'type', 'reference', 'amount_minor', 'currency', 'status'])),
        );
    }

    public static function sign(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, (string) config('payments.fake.webhook_secret'));
    }

    private function defaultOutcome(): PaymentAttemptStatus
    {
        return match (config('payments.fake.default_outcome')) {
            'paid' => PaymentAttemptStatus::Paid,
            'failed' => PaymentAttemptStatus::Failed,
            default => PaymentAttemptStatus::Pending,
        };
    }

    private function assertReachable(): void
    {
        if (self::$unreachable) {
            throw new \RuntimeException('O fornecedor não respondeu.');
        }
    }
}
