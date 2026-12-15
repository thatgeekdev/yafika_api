<?php

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Services\Payments\Data\PaymentRequest;
use App\Services\Payments\Gateways\CashGateway;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\PaymentGatewayManager;

beforeEach(function () {
    FakeGateway::reset();
    config(['payments.fake.default_outcome' => 'pending', 'payments.fake.webhook_secret' => 'segredo-de-teste']);
});

function fakePayment(string $reference): Payment
{
    $payment = new Payment(['provider' => 'fake', 'provider_reference' => $reference, 'status' => PaymentAttemptStatus::Pending]);
    $payment->status = PaymentAttemptStatus::Pending;

    return $payment;
}

describe('fake gateway', function () {
    it('starts payments as pending with a reference, and is told the outcome', function () {
        $gateway = new FakeGateway;

        $started = $gateway->initiate(new PaymentRequest('YF-000001', 85782, 'MZN', '+258841234567'));

        expect($started->status)->toBe(PaymentAttemptStatus::Pending)
            ->and($started->providerReference)->toStartWith('FAKE-');

        $payment = fakePayment($started->providerReference);
        expect($gateway->status($payment)->status)->toBe(PaymentAttemptStatus::Pending);

        FakeGateway::complete($started->providerReference);
        expect($gateway->status($payment)->status)->toBe(PaymentAttemptStatus::Paid);
    });

    it('can fail and expire a payment', function () {
        $gateway = new FakeGateway;
        $a = $gateway->initiate(new PaymentRequest('A', 100, 'MZN'))->providerReference;
        $b = $gateway->initiate(new PaymentRequest('B', 100, 'MZN'))->providerReference;

        FakeGateway::fail($a);
        FakeGateway::expire($b);

        expect($gateway->status(fakePayment($a))->status)->toBe(PaymentAttemptStatus::Failed)
            ->and($gateway->status(fakePayment($a))->failureCode)->toBe('declined')
            ->and($gateway->status(fakePayment($b))->status)->toBe(PaymentAttemptStatus::Expired);
    });

    it('follows the configured default outcome', function () {
        config(['payments.fake.default_outcome' => 'paid']);
        $gateway = new FakeGateway;
        $reference = $gateway->initiate(new PaymentRequest('A', 100, 'MZN'))->providerReference;

        expect($gateway->status(fakePayment($reference))->status)->toBe(PaymentAttemptStatus::Paid);
    });

    it('simulates an unreachable provider', function () {
        FakeGateway::$unreachable = true;

        expect(fn () => (new FakeGateway)->initiate(new PaymentRequest('A', 100, 'MZN')))->toThrow(RuntimeException::class);
    });

    it('records refunds', function () {
        $result = (new FakeGateway)->refund(fakePayment('FAKE-X'), 5000, 'Pedido recusado');

        expect($result->succeeded)->toBeTrue()
            ->and(FakeGateway::$refunds)->toBe([['reference' => 'FAKE-X', 'amount' => 5000, 'reason' => 'Pedido recusado']]);
    });

    it('verifies webhook signatures', function () {
        $body = json_encode(['event_id' => 'evt-1', 'type' => 'payment.updated', 'reference' => 'FAKE-X', 'amount_minor' => 85782, 'currency' => 'MZN', 'status' => 'paid']);

        $good = (new FakeGateway)->parseWebhook($body, ['x-fake-signature' => FakeGateway::sign($body)]);
        $bad = (new FakeGateway)->parseWebhook($body, ['x-fake-signature' => 'falsa']);
        $none = (new FakeGateway)->parseWebhook($body, []);

        expect($good->authentic)->toBeTrue()
            ->and($good->providerEventId)->toBe('evt-1')
            ->and($good->status)->toBe(PaymentAttemptStatus::Paid)
            ->and($good->amountMinor)->toBe(85782)
            ->and($bad->authentic)->toBeFalse()
            ->and($none->authentic)->toBeFalse();
    });

    it('does not understand a body that is not an event', function () {
        expect((new FakeGateway)->parseWebhook('não é json', []))->toBeNull()
            ->and((new FakeGateway)->parseWebhook('{"a":1}', []))->toBeNull();
    });

    it('keeps only the safe fields of the payload', function () {
        $body = json_encode(['event_id' => 'e', 'type' => 't', 'status' => 'paid', 'phone' => '+258841234567', 'secret' => 'x']);

        $event = (new FakeGateway)->parseWebhook($body, []);

        expect($event->payload)->not->toHaveKey('phone')->not->toHaveKey('secret');
    });
});

describe('cash gateway', function () {
    it('stays pending until delivery, with no webhooks or automatic refunds', function () {
        $gateway = new CashGateway;

        expect($gateway->initiate(new PaymentRequest('YF-000001', 100, 'MZN'))->status)->toBe(PaymentAttemptStatus::Pending)
            ->and($gateway->parseWebhook('{}', []))->toBeNull()
            ->and($gateway->refund(fakePayment('x'), 100, 'x')->succeeded)->toBeFalse()
            ->and($gateway->provider())->toBe('cash');
    });
});

describe('manager', function () {
    it('always has cash, and mpesa only when a driver is configured', function () {
        $manager = new PaymentGatewayManager;

        config(['payments.mpesa.driver' => null]);
        expect($manager->supports(PaymentMethod::Cash))->toBeTrue()
            ->and($manager->supports(PaymentMethod::Mpesa))->toBeFalse()
            ->and($manager->for(PaymentMethod::Mpesa))->toBeNull();

        config(['payments.mpesa.driver' => 'fake']);
        expect($manager->supports(PaymentMethod::Mpesa))->toBeTrue()
            ->and($manager->for(PaymentMethod::Mpesa))->toBeInstanceOf(FakeGateway::class);

        config(['payments.mpesa.driver' => 'desconhecido']);
        expect($manager->supports(PaymentMethod::Mpesa))->toBeFalse();
    });

    it('finds the adapter registered on a payment', function () {
        $manager = new PaymentGatewayManager;

        expect($manager->byProvider('cash'))->toBeInstanceOf(CashGateway::class)
            ->and($manager->byProvider('fake'))->toBeInstanceOf(FakeGateway::class)
            ->and($manager->byProvider('outro'))->toBeNull();
    });
});
