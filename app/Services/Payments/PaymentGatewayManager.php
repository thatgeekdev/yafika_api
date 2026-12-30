<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Services\Payments\Gateways\CashGateway;
use App\Services\Payments\Gateways\FakeGateway;

/**
 * Escolhe o adaptador de cada método de pagamento. Um método sem adaptador
 * configurado está indisponível (a API recusa-o com um erro claro).
 */
class PaymentGatewayManager
{
    public function supports(PaymentMethod $method): bool
    {
        return $this->resolve($method) !== null;
    }

    public function for(PaymentMethod $method): ?PaymentGateway
    {
        return $this->resolve($method);
    }

    /**
     * O adaptador que ficou registado num pagamento (por nome do fornecedor).
     */
    public function byProvider(string $provider): ?PaymentGateway
    {
        return match ($provider) {
            'cash' => app(CashGateway::class),
            'fake' => app(FakeGateway::class),
            default => null,
        };
    }

    private function resolve(PaymentMethod $method): ?PaymentGateway
    {
        return match ($method) {
            PaymentMethod::Cash => app(CashGateway::class),
            // O pagamento directo não passa por fornecedor: a loja confirma o que recebeu.
            PaymentMethod::Direct => null,
            PaymentMethod::Mpesa => match (config('payments.mpesa.driver')) {
                'fake' => app(FakeGateway::class),
                default => null,
            },
        };
    }
}
